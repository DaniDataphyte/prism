import sys
import unittest
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from worker import Collector, canonical_url, parse_date


class WorkerTests(unittest.TestCase):
    def config(self):
        return {'allowed_hosts': ['example.com'], 'feed_url': 'https://example.com/feed/',
                'starts_on': '2026-08-19', 'keywords': ['election'], 'limit': 1}

    def test_observatory_skips_routine_coverage_but_keeps_incidents(self):
        collector = Collector(dict(self.config(), project_slug='security-observatory'))
        for headline in (
            'US adds 15 Nigerians to deportation list, total hits 172',
            'Cuban president leads protest as world leaders condemn US airstrikes',
            'General Election: INEC Lagos commences training of supervisory presiding officers',
            '2027: Okorocha advises South East clergy to support Tinubu to pave way for Igbo presidency',
        ):
            self.assertFalse(collector._incident_in_scope(headline, ''), headline)
            self.assertTrue(Collector(self.config())._incident_in_scope(headline, ''))
        for headline in ('Gunmen attack Benue commissioner, shoot sister',
                         'Two officials abducted during INEC training in Lagos',
                         'Election observers threatened in Kano',
                         'Election observers witness an attack on voters in Lagos',
                         'Election monitors saw voters being stabbed in Lagos',
                         'Plateau road crash kills one, injures 17'):
            self.assertTrue(collector._incident_in_scope(headline, ''), headline)

    def test_daily_window_uses_lagos_midnight_and_project_cutoff(self):
        c = Collector(dict(self.config(), target_day='2026-08-20'))
        self.assertFalse(c._in_scope(parse_date('2026-08-19T22:59:59Z')))
        self.assertTrue(c._in_scope(parse_date('2026-08-19T23:00:00Z')))
        self.assertTrue(c._in_scope(parse_date('2026-08-20T22:59:59Z')))
        self.assertFalse(c._in_scope(parse_date('2026-08-20T23:00:00Z')))
        c.config['ends_at'] = '2026-08-20T12:00:00Z'
        self.assertFalse(c._in_scope(parse_date('2026-08-20T12:00:01Z')))

    def test_archive_batch_resumes_from_saved_links(self):
        listing = 'https://example.com/archive'
        config = dict(self.config(), archive_urls=[listing], link_selector='.live a', archive_link_selector='.tdb-category-loop-posts h3.entry-title a[href]', archive_task={'page': 0})
        collector = Collector(config)
        headlines = ''.join(f'<h3 class="entry-title"><a href="/article/{i}">News</a></h3>' for i in range(6))
        links = f'<div class="live"><a href="/current">Current news</a></div><div class="tdb-category-loop-posts">{headlines}</div>'.encode()
        article = b'<h1>Election</h1><time datetime="2026-09-01"></time><article><p>Election news</p></article>'
        with patch.object(collector, 'permitted', return_value=True), patch.object(collector, 'check_url'), patch.object(collector, 'fetch', side_effect=[links] + [article] * 5):
            first = collector.collect()
        self.assertEqual(len(first['items']), 5)
        config['archive_task']['remaining'] = first['remaining']
        collector = Collector(config)
        with patch.object(collector, 'permitted', return_value=True), patch.object(collector, 'check_url'), patch.object(collector, 'fetch', return_value=article) as fetch:
            second = collector.collect()
        fetch.assert_called_once_with('https://example.com/article/5')
        self.assertEqual(second['remaining'], [])

    def test_tracking_removed_but_content_query_preserved(self):
        self.assertEqual(canonical_url('https://EXAMPLE.com/story?id=4&utm_source=x#top'), 'https://example.com/story?id=4')

    def test_dates_normalized_and_missing_date_not_invented(self):
        self.assertIsNone(parse_date('invalid'))
        self.assertIsNone(parse_date(None))
        self.assertEqual(parse_date('Tue, 01 Sep 2026 12:00:00 +0200').isoformat(), '2026-09-01T10:00:00+00:00')

    def test_unconfigured_host_and_private_ip_rejected(self):
        c = Collector(self.config())
        with self.assertRaises(ValueError):
            c.check_url('https://internal.example/story')
        with patch('worker.socket.getaddrinfo', return_value=[(None, None, None, None, ('127.0.0.1', 443))]):
            with self.assertRaises(ValueError):
                c.check_url('https://example.com/story')

    def test_scope_relevance_and_body_extraction(self):
        c = Collector(self.config())
        feed = b'''<rss><channel>
          <item><title>Election old</title><link>https://example.com/old</link><pubDate>Tue, 18 Aug 2026 10:00:00 GMT</pubDate></item>
          <item><title>Sports report</title><link>https://example.com/sport</link><pubDate>Tue, 01 Sep 2026 10:00:00 GMT</pubDate></item>
          <item><title>Election report</title><link>https://example.com/story?utm_source=x</link><pubDate>Tue, 01 Sep 2026 10:00:00 GMT</pubDate><description>Evidence.</description></item>
        </channel></rss>'''
        with patch.object(c, 'permitted', return_value=True), patch.object(c, 'check_url'), patch.object(c, 'fetch', side_effect=[feed, b'<article><nav>Menu</nav><p>Source evidence.</p></article>']):
            result = c.collect()
        self.assertEqual(result['skipped'], 2)
        self.assertEqual(len(result['items']), 1)
        self.assertEqual(result['items'][0]['source_url'], 'https://example.com/story')
        self.assertEqual(result['items'][0]['body'], 'Source evidence.')

    def test_unclosed_paragraphs_do_not_duplicate_article(self):
        c = Collector(self.config())
        feed = b'<rss><channel><item><title>Election report</title><link>https://example.com/story</link><pubDate>Tue, 01 Sep 2026 10:00:00 GMT</pubDate></item></channel></rss>'
        with patch.object(c, 'permitted', return_value=True), patch.object(c, 'check_url'), patch.object(c, 'fetch', side_effect=[feed, b'<article><p>First paragraph.<p>Second paragraph.<p>Third paragraph.</article>']):
            result = c.collect()
        self.assertEqual(result['items'][0]['body'], 'First paragraph.\n\nSecond paragraph.\n\nThird paragraph.')

    def test_project_specific_fields_are_extracted_from_configured_selectors(self):
        config = self.config()
        config['field_selectors'] = {'amount': {'selector': '.amount', 'transform': 'number'}, 'region': {'selector': 'meta[name="region"]', 'attribute': 'content'}, 'labels': {'selector': '.label', 'multiple': True}}
        collector = Collector(config)
        feed = b'<rss><channel><item><title>Election report</title><link>https://example.com/story</link><pubDate>Tue, 01 Sep 2026 10:00:00 GMT</pubDate></item></channel></rss>'
        html = b'<meta name="region" content="north"><article><p>Evidence</p><span class="amount">2,500</span><span class="label">one</span><span class="label">two</span></article>'
        with patch.object(collector, 'permitted', return_value=True), patch.object(collector, 'check_url'), patch.object(collector, 'fetch', side_effect=[feed, html]):
            item = collector.collect()['items'][0]
        self.assertEqual(item['amount'], 2500)
        self.assertEqual(item['region'], 'north')
        self.assertEqual(item['labels'], ['one', 'two'])

    def test_embedded_feed_content_avoids_an_article_request(self):
        config = self.config()
        config['adapter'] = 'feed_content'
        collector = Collector(config)
        content = '<p>' + ('Published article evidence. ' * 25) + '</p>'
        feed = ('<rss xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel><item><title>Election report</title><link>https://example.com/story</link><pubDate>Tue, 01 Sep 2026 10:00:00 GMT</pubDate><content:encoded><![CDATA[' + content + ']]></content:encoded></item></channel></rss>').encode()
        with patch.object(collector, 'permitted', return_value=True), patch.object(collector, 'check_url'), patch.object(collector, 'fetch', return_value=feed) as fetch:
            result = collector.collect()
        self.assertEqual(result['mode'], 'feed_content')
        self.assertEqual(len(result['items']), 1)
        self.assertGreater(len(result['items'][0]['body']), 400)
        fetch.assert_called_once_with(config['feed_url'])

    def test_feed_excerpt_falls_back_to_article_fetch_with_diagnostics(self):
        config = self.config()
        config.update(adapter='feed_content', fallbacks=['rss'])
        collector = Collector(config)
        feed = b'<rss xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel><item><title>Election report</title><link>https://example.com/story</link><pubDate>Tue, 01 Sep 2026 10:00:00 GMT</pubDate><content:encoded>Short excerpt</content:encoded></item></channel></rss>'
        with patch.object(collector, 'permitted', return_value=True), patch.object(collector, 'check_url'), patch.object(collector, 'fetch', side_effect=[feed, feed, b'<article><p>Actual article text.</p></article>']):
            result = collector.collect()
        self.assertEqual(result['mode'], 'rss')
        self.assertEqual([a['method'] for a in result['attempts']], ['feed_content', 'rss'])
        self.assertEqual(result['items'][0]['body'], 'Actual article text.')

    def test_listing_discovery_extracts_article_metadata_and_deduplicates_urls(self):
        config = self.config()
        config.update(adapter='html', url='https://example.com', listing_urls=['https://example.com'])
        collector = Collector(config)
        listing = b'<h2><a href="/story?utm_source=x">Election report</a></h2><h2><a href="/story">Election report duplicate</a></h2><h2><a href="https://private.example/story">Election foreign source</a></h2>'
        article = b'<meta property="og:title" content="Election article"><script type="application/ld+json">{"@type":"NewsArticle","datePublished":"2026-09-01T10:00:00Z","author":{"name":"Reporter"}}</script><article><p>Election evidence.</p></article>'
        with patch.object(collector, 'permitted', return_value=True), patch.object(collector, 'check_url'), patch.object(collector, 'fetch', side_effect=[listing, article]) as fetch:
            result = collector.collect()
        self.assertEqual(len(result['items']), 1)
        self.assertEqual(fetch.call_count, 2)
        self.assertEqual(result['items'][0]['author'], 'Reporter')
        self.assertEqual(result['items'][0]['source_url'], 'https://example.com/story')
        self.assertEqual(result['mode'], 'html')

    def test_empty_fallback_does_not_discard_successful_partial_collection(self):
        config = self.config()
        config.update(adapter='feed_content', fallbacks=['html'])
        collector = Collector(config)
        partial = {'items': [{'title': 'Useful article'}], 'errors': [{'error': 'One article failed'}], 'skipped': 0, 'mode': 'feed_content'}
        empty = {'items': [], 'errors': [], 'skipped': 0, 'mode': 'html'}
        with patch.object(collector, '_collect_rss', return_value=partial), patch.object(collector, '_collect_html', return_value=empty):
            result = collector.collect()
        self.assertEqual(len(result['items']), 1)
        self.assertEqual(result['mode'], 'feed_content')
        self.assertEqual(len(result['attempts']), 2)

    def test_browser_fallback_failure_remains_an_explicit_failure(self):
        config = self.config()
        config.update(adapter='rss', fallbacks=['browser'], url='https://example.com')
        collector = Collector(config)
        with patch.object(collector, 'permitted', return_value=True), patch.object(collector, 'fetch', side_effect=ValueError('Website browser challenge remains')):
            with self.assertRaises(ValueError) as error:
                collector.collect()
        self.assertIn('browser challenge', str(error.exception))
        self.assertEqual([a['method'] for a in error.exception.attempts], ['rss', 'browser'])

    def test_missing_date_is_skipped_and_article_failure_is_reported(self):
        c = Collector(self.config())
        feed = b'''<rss><channel><item><title>Election undated</title><link>https://example.com/no-date</link></item>
          <item><title>Election report</title><link>https://example.com/story</link><pubDate>Tue, 01 Sep 2026 10:00:00 GMT</pubDate></item></channel></rss>'''
        with patch.object(c, 'permitted', return_value=True), patch.object(c, 'check_url'), patch.object(c, 'fetch', side_effect=[feed, b'<html>Not article text</html>']):
            result = c.collect()
        self.assertEqual(result['items'], [])
        self.assertEqual(result['skipped'], 1)
        self.assertEqual(len(result['errors']), 1)

    def test_atom_and_probe_rejects_html(self):
        c = Collector(self.config())
        atom = b'''<feed xmlns="http://www.w3.org/2005/Atom"><entry><title>Election report</title><link href="https://example.com/story"/><published>2026-09-01T10:00:00Z</published></entry></feed>'''
        with patch.object(c, 'permitted', return_value=True), patch.object(c, 'check_url'), patch.object(c, 'fetch', side_effect=[atom, b'<article><p>Article text</p></article>']):
            self.assertEqual(len(c.collect()['items']), 1)
        c.config['probe'] = True
        with patch.object(c, 'permitted', return_value=True), patch.object(c, 'fetch', return_value=b'<html><p>Blocked</p></html>'):
            with self.assertRaises(ValueError):
                c.collect()

    def test_disallowed_feed_is_not_fetched(self):
        c = Collector(self.config())
        with patch.object(c, 'permitted', return_value=False), patch.object(c, 'fetch') as fetch:
            with self.assertRaises(ValueError):
                c.collect()
            fetch.assert_not_called()


if __name__ == '__main__':
    unittest.main()
