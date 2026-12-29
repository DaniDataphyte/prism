"""Bounded feed, embedded-feed-content, listing-page and browser collectors.
All configuration is received on stdin from MySQL. Results stay unapproved.
"""
import email.utils
import hashlib
import importlib.util
from pathlib import Path
import ipaddress
import json
import re
import socket
import sys
import time
from zoneinfo import ZoneInfo
from datetime import datetime, timezone
from urllib.parse import urljoin, urlsplit, urlunsplit, parse_qsl, urlencode
from urllib.robotparser import RobotFileParser

import requests
from bs4 import BeautifulSoup
from defusedxml import ElementTree

USER_AGENT = 'PRISM-Monitor/0.1'
MAX_BYTES = 3_000_000
METHODS = {'rss', 'feed_content', 'html', 'browser'}


def canonical_url(url):
    p = urlsplit(url)
    query = [(k, v) for k, v in parse_qsl(p.query, keep_blank_values=True)
             if not k.lower().startswith('utm_') and k.lower() not in {'fbclid', 'gclid'}]
    return urlunsplit((p.scheme.lower(), p.netloc.lower(), p.path or '/', urlencode(sorted(query)), ''))


def parse_date(value):
    if not value or not isinstance(value, str):
        return None
    try:
        result = email.utils.parsedate_to_datetime(value)
    except (ValueError, TypeError):
        try:
            result = datetime.fromisoformat(value.replace('Z', '+00:00'))
        except (ValueError, TypeError):
            return None
    return (result if result.tzinfo else result.replace(tzinfo=timezone.utc)).astimezone(timezone.utc)


class CollectionError(ValueError):
    def __init__(self, message, attempts):
        super().__init__(message)
        self.attempts = attempts


class Collector:
    def __init__(self, config):
        self.config = config
        self.allowed_hosts = set(config['allowed_hosts'])
        self.session = requests.Session()
        self.session.trust_env = False
        self.session.headers['User-Agent'] = USER_AGENT
        self.robots = {}
        self.last_request = 0.0
        self.method = 'rss'
        self.browser = None

    def check_url(self, url, extra_hosts=()):
        p = urlsplit(url)
        if p.scheme != 'https' or p.hostname not in self.allowed_hosts | set(extra_hosts) or p.username or p.password or p.port not in (None, 443):
            raise ValueError('URL is outside the configured HTTPS source hosts')
        for addr in socket.getaddrinfo(p.hostname, 443, type=socket.SOCK_STREAM):
            if not ipaddress.ip_address(addr[4][0]).is_global:
                raise ValueError('Source resolved to a non-public address')

    def _pace(self):
        time.sleep(max(0, 1.0 - (time.monotonic() - self.last_request)))
        self.last_request = time.monotonic()

    def _http_fetch(self, url):
        for _ in range(5):
            self.check_url(url)
            self._pace()
            with self.session.get(url, timeout=(10, 25), stream=True, allow_redirects=False) as response:
                if response.is_redirect:
                    url = urljoin(url, response.headers['Location'])
                    continue
                response.raise_for_status()
                data = bytearray()
                for chunk in response.iter_content(65536):
                    data.extend(chunk)
                    if len(data) > MAX_BYTES:
                        raise ValueError('Source response exceeds the collection size limit')
                return bytes(data)
        raise ValueError('Too many redirects')

    def fetch(self, url):
        if self.method != 'browser':
            return self._http_fetch(url)
        self.check_url(url)
        self._pace()
        if self.browser is None:
            from browser_fetcher import BrowserFetcher
            self.browser = BrowserFetcher(self.check_url, self.config.get('asset_hosts', []))
        return self.browser.fetch(url)

    def permitted(self, url):
        origin = urlunsplit((*urlsplit(url)[:2], '', '', ''))
        cache_key = (origin, self.method == 'browser')
        if cache_key not in self.robots:
            rp = RobotFileParser(origin + '/robots.txt')
            try:
                # A plain text robots response need not launch a browser.
                data = self._http_fetch(origin + '/robots.txt')
                rp.parse(data.decode('utf-8', errors='replace').splitlines())
            except requests.HTTPError as error:
                if error.response.status_code == 404:
                    rp.parse([])
                else:
                    raise ValueError('Cannot verify robots.txt access') from error
            self.robots[cache_key] = rp
        return self.robots[cache_key].can_fetch(USER_AGENT, url)

    def _relevant(self, text):
        if (self.config.get('project_slug') == 'security-observatory'
                and 'election' in self.config.get('keywords', [])
                and re.search(r'\b(?:poll|electoral) (?:observers?|monitors?)\b', text, re.I)):
            return True
        return not self.config.get('keywords') or any(
            re.search(r'\b' + re.escape(k) + r'\b', text, re.I) for k in self.config['keywords'])

    def _incident_in_scope(self, title, lead):
        if self.config.get('project_slug') != 'security-observatory':
            return True

        # Discovery is intentionally broad. Reject routine coverage using the subject
        # of the headline, while retaining reports of harm at those same activities.
        subject = title.casefold()
        routine = (
            re.search(r'\b(?:deportation list|deportation flights?)\b', subject)
            or (re.search(r'\b(?:inec|electoral|election|presiding officers?)\b', subject)
                and re.search(r'\b(?:training|train(?:s|ed)?|workshop)\b', subject))
            or (re.search(r'\b(?:support|endorse(?:s|d|ment)?|rallies|backs?)\b', subject)
                and re.search(r'\b(?:clergy|re-election|presidency|candidate|campaign)\b', subject))
            or (re.search(r'\b(?:cuba[n]?|havana|washington|ukraine|kyiv)\b', subject)
                and re.search(r'\b(?:protests?|airstrikes?|deportations?)\b', subject))
        )
        electoral = re.search(r'\b(?:elections?|electoral|polling|inec|campaign|ballots?|poll observers?|poll monitors?|re-election)\b', subject)
        if not (routine or electoral):
            return True

        opening = title + ' ' + lead[:650]
        local = re.search(r'\b(?:Nigeria|Abuja|Lagos|Owerri|Benue|Plateau|Borno|Kano|Kaduna|Abia|Adamawa|Akwa Ibom|Anambra|Bauchi|Bayelsa|Cross River|Delta State|Ebonyi|Edo|Ekiti|Enugu|Gombe|Imo|Jigawa|Katsina|Kebbi|Kogi|Kwara|Nasarawa|Niger State|Ogun|Ondo|Osun|Oyo|Rivers State|Sokoto|Taraba|Yobe|Zamfara|FCT)\b', opening, re.I)
        harm = re.search(r'\b(?:killed|injured|wounded|stabbed|shot|shoot(?:s|ing)?|attack(?:s|ed)?|assault(?:s|ed)?|beat(?:en)?|threaten(?:s|ed)?|threats?|intimidat(?:ed|ion)|abduct(?:ed|ion)|kidnapped|bombed|set ablaze|snatch(?:ed|ing)|disrupted|stolen|clashes|crash|stampede)\b', opening, re.I)
        return bool(local and harm)

    def _in_scope(self, date):
        cutoff = datetime.fromisoformat(self.config['starts_on']).replace(tzinfo=timezone.utc)
        if date is not None and self.config.get('target_day') and date.astimezone(ZoneInfo('Africa/Lagos')).date().isoformat() != self.config['target_day']:
            return False
        return date is not None and cutoff <= date <= min(datetime.now(timezone.utc), parse_date(self.config.get('ends_at')) or datetime.max.replace(tzinfo=timezone.utc))

    def _limit(self):
        return min(max(int(self.config.get('limit', 30)), 1), 100)

    def _body(self, page, embedded=False):
        for junk in page.select('script, style, nav, footer, aside, .related-news, .related-articles, .sharedaddy'):
            junk.decompose()
        if embedded:
            paragraphs = [p.get_text(' ', strip=True) for p in page.select('p')]
            body = '\n\n'.join(p for p in paragraphs if p) or page.get_text(' ', strip=True)
            if len(body) < self.config.get('min_feed_body_chars', 400):
                raise ValueError('Feed content is an excerpt; full article extraction is needed')
            return body
        for selector in self.config.get('body_selectors', ['.entry-content', '.post-content', '.article-content', '.single-content', 'article']):
            element = page.select_one(selector)
            if element:
                paragraphs = [p.get_text(' ', strip=True) for p in element.select('p')]
                body = '\n\n'.join(p for p in paragraphs if p)
                if body:
                    return body
        raise ValueError('No article body matched; a source-specific selector is needed')

    def _extra_fields(self, page):
        fields = {}
        for key, spec in self.config.get('field_selectors', {}).items():
            elements = page.select(spec['selector'])
            if not elements:
                continue
            def extract(element):
                value = element.get(spec['attribute'], '') if spec.get('attribute') else element.get_text(' ', strip=True)
                if spec.get('transform') == 'number':
                    return float(value.replace(',', '').strip())
                if spec.get('transform') == 'boolean':
                    if value.lower().strip() not in {'true', 'false', 'yes', 'no', '1', '0'}:
                        raise ValueError('Unrecognized boolean value for ' + key)
                    return value.lower().strip() in {'true', 'yes', '1'}
                if spec.get('transform') == 'datetime':
                    result = parse_date(value)
                    if result is None:
                        raise ValueError('Unrecognized date for ' + key)
                    return result.isoformat()
                return value
            fields[key] = [extract(e) for e in elements] if spec.get('multiple') else extract(elements[0])
        return fields

    def _collect_rss(self, embedded=False):
        feed_url = self.config.get('feed_url')
        if not feed_url:
            raise ValueError('No feed URL configured for this method')
        if not self.permitted(feed_url):
            raise ValueError('Feed is disallowed by robots.txt')
        root = ElementTree.fromstring(self.fetch(feed_url))
        if root.tag.split('}')[-1] not in {'rss', 'feed', 'RDF'}:
            raise ValueError('Source did not return an RSS or Atom feed')
        nodes = root.findall('.//item') or root.findall('{http://www.w3.org/2005/Atom}entry')
        if self.config.get('probe'):
            return {'items': [], 'skipped': 0, 'errors': [], 'mode': self.method, 'discovered': len(nodes)}
        items, errors, skipped, attempts = [], [], 0, 0
        seen = set()
        for node in nodes[:200]:
            if attempts >= self._limit():
                break
            def text(*names):
                for child in node:
                    if child.tag.split('}')[-1] in names:
                        return ''.join(child.itertext()).strip()
                return ''
            link = text('link')
            if not link:
                for child in node:
                    if child.tag.split('}')[-1] == 'link' and child.attrib.get('rel', 'alternate') == 'alternate':
                        link = child.attrib.get('href', '')
                        break
            title = BeautifulSoup(text('title'), 'html.parser').get_text(' ', strip=True)
            description = BeautifulSoup(text('description', 'summary'), 'html.parser').get_text(' ', strip=True)
            published = parse_date(text('pubDate', 'published', 'date'))
            if not self._in_scope(published) or not self._relevant(title + ' ' + description + (' ' + text('encoded', 'content') if embedded else '')):
                skipped += 1
                continue
            url = canonical_url(urljoin(feed_url, link))
            if not link or url in seen:
                skipped += 1
                continue
            seen.add(url)
            attempts += 1
            try:
                self.check_url(url)
                if embedded:
                    content = text('encoded', 'content')
                    if not content:
                        raise ValueError('Feed has no embedded article content')
                    page = BeautifulSoup(content, 'html5lib')
                else:
                    if not self.permitted(url):
                        raise ValueError('Article is disallowed by robots.txt')
                    page = BeautifulSoup(self.fetch(url), 'html5lib')
                extra = self._extra_fields(page)
                body = self._body(page, embedded=embedded)
                item = {'source_url': url, 'title': title[:255], 'summary': description[:10000],
                        'body': body[:500000], 'author': text('creator', 'author')[:255], 'published_at': published.isoformat()}
                if not self._incident_in_scope(title, (description[:300] + " " + body[:650]).strip()):
                    skipped += 1
                    continue
                items.append(item | extra)
            except Exception as error:
                errors.append({'url': url, 'error': str(error)[:500]})
        return {'items': items, 'skipped': skipped, 'errors': errors, 'mode': self.method, 'discovered': len(nodes)}

    def _metadata(self, page):
        def meta(*names):
            for name in names:
                element = page.find('meta', attrs={'property': name}) or page.find('meta', attrs={'name': name})
                if element and element.get('content'):
                    return element['content']
            return ''
        article = {}
        def visit(value):
            nonlocal article
            if isinstance(value, list):
                for item in value:
                    visit(item)
            elif isinstance(value, dict):
                types = value.get('@type', [])
                if isinstance(types, str):
                    types = [types]
                if any(t in {'NewsArticle', 'Article', 'ReportageNewsArticle', 'BlogPosting'} for t in types):
                    article = value
                if '@graph' in value:
                    visit(value['@graph'])
        for script in page.select('script[type="application/ld+json"]'):
            try:
                visit(json.loads(script.string or script.get_text()))
            except (ValueError, TypeError):
                pass
        time_element = page.select_one('time[datetime]')
        published = parse_date(meta('article:published_time', 'datePublished', 'pubdate') or article.get('datePublished') or (time_element.get('datetime') if time_element else ''))
        h1 = page.find('h1')
        title = meta('og:title') or article.get('headline') or (h1.get_text(' ', strip=True) if h1 else '')
        author = meta('author') or article.get('author', '')
        if isinstance(author, list):
            author = ', '.join(a.get('name', '') if isinstance(a, dict) else str(a) for a in author)
        if isinstance(author, dict):
            author = author.get('name', '')
        return {'title': str(title)[:255], 'published_at': published,
                'summary': str(meta('description', 'og:description') or article.get('description', ''))[:10000], 'author': str(author)[:255]}

    def _collect_html(self):
        candidates = {}
        errors = []
        urls = self.config.get('listing_urls') or [self.config.get('url')]
        for listing in urls[:3]:
            try:
                if not self.permitted(listing):
                    raise ValueError('Listing page is disallowed by robots.txt')
                page = BeautifulSoup(self.fetch(listing), 'html5lib')
                links = page.select(self.config.get('link_selector', 'h1 a[href], h2 a[href], h3 a[href]'))
                for link in links[:300]:
                    url = canonical_url(urljoin(listing, link.get('href', '')))
                    if urlsplit(url).hostname not in self.allowed_hosts:
                        continue
                    pattern = self.config.get('article_url_pattern')
                    if pattern and not re.search(pattern, url):
                        continue
                    title = link.get_text(' ', strip=True)
                    if title and self._relevant(title):
                        candidates.setdefault(url, title)
            except Exception as error:
                errors.append({'url': listing, 'error': str(error)[:500]})
        if not candidates and errors:
            raise ValueError(errors[0]['error'])
        if self.config.get('probe'):
            if not candidates:
                raise ValueError('Listing loaded but no relevant article links matched')
            return {'items': [], 'errors': errors, 'skipped': 0, 'mode': self.method, 'discovered': len(candidates)}
        return self._extract_articles(list(candidates)[:self._limit()], errors, len(candidates))

    def _extract_articles(self, urls, errors, discovered):
        items, skipped = [], 0
        for url in urls:
            try:
                self.check_url(url)
                if not self.permitted(url):
                    raise ValueError('Article is disallowed by robots.txt')
                page = BeautifulSoup(self.fetch(url), 'html5lib')
                data = self._metadata(page)
                published = data.pop('published_at')
                if self.config.get('archive_task') and published is None:
                    raise ValueError('Missing publication date')
                if not self._in_scope(published):
                    skipped += 1
                    continue
                if not data['title']:
                    raise ValueError('Article headline was not found')
                extra = self._extra_fields(page)
                body = self._body(page)
                if not self._relevant(data['title'] + ' ' + body) or not self._incident_in_scope(data['title'], body):
                    skipped += 1
                    continue
                items.append(data | {'body': body[:500000], 'published_at': published.isoformat(), 'source_url': url} | extra)
            except Exception as error:
                errors.append({'url': url, 'error': str(error)[:500]})
        return {'items': items, 'errors': errors, 'skipped': skipped, 'mode': self.method, 'discovered': discovered}

    def _archive_batch(self):
        task = self.config['archive_task']
        self.method = 'browser' if self.config.get('adapter') == 'browser' else 'html'
        urls = task.get('remaining')
        fresh_listing = urls is None
        if fresh_listing:
            listing = self.config['archive_urls'][task['page']]
            if not self.permitted(listing):
                raise ValueError('Archive page is disallowed by robots.txt')
            page = BeautifulSoup(self.fetch(listing), 'html5lib')
            urls = []
            selector = self.config.get('archive_link_selector') or self.config.get('link_selector') or 'h1 a[href], h2 a[href], h3 a[href]'
            for link in page.select(selector):
                url = canonical_url(urljoin(listing, link.get('href', '')))
                if urlsplit(url).hostname in self.allowed_hosts and re.search(self.config.get('article_url_pattern') or '.', url):
                    urls.append(url)
            urls = list(dict.fromkeys(urls))
            if not urls or len(urls) > 2000:
                raise ValueError('Archive page needs review: no matching links or more than 2000 candidates')
        result = self._extract_articles(urls[:5], [], len(urls))
        if fresh_listing and self.config.get('target_day'):
            result['listing_candidates'] = urls
        result['remaining'] = [item['url'] for item in result['errors']] + urls[5:]
        return result

    def collect(self):
        methods = [self.config.get('adapter', 'rss')] + self.config.get('fallbacks', [])
        attempts, best, last_error = [], None, None
        try:
            if self.config.get('archive_task'):
                return self._archive_batch()
            for method in dict.fromkeys(methods):
                self.method = method
                try:
                    if method not in METHODS:
                        raise ValueError('Unknown collection method: ' + str(method))
                    result = self._collect_rss(embedded=method == 'feed_content') if method in {'rss', 'feed_content'} else self._collect_html()
                    attempts.append({'method': method, 'status': 'partial' if result['errors'] else 'passed', 'collected': len(result['items']), 'discovered': result.get('discovered', 0), 'errors': result['errors']})
                    result['attempts'] = list(attempts)
                    if not result['errors'] and (result['items'] or self.config.get('probe')):
                        return result
                    if best is None or (len(result['items']), -len(result['errors'])) > (len(best['items']), -len(best['errors'])):
                        best = result
                except Exception as error:
                    last_error = error
                    attempts.append({'method': method, 'status': 'failed', 'error': str(error)[:1000]})
            if best is not None:
                best['attempts'] = attempts
                return best
            raise CollectionError('All configured collection methods failed: ' + str(last_error), attempts)
        finally:
            if self.browser:
                self.browser.close()


if __name__ == '__main__':
    try:
        config = json.load(sys.stdin)
        collector = Collector(config)
        if config.get('script'):
            name = config['script']
            if not re.fullmatch(r'[a-z][a-z0-9_]{1,80}', name):
                raise ValueError('Invalid source script name')
            path = Path(__file__).parent / 'sources' / (name + '.py')
            if hashlib.sha256(path.read_bytes()).hexdigest() != config.get('script_hash'):
                raise ValueError('Source script has changed since testing')
            spec = importlib.util.spec_from_file_location('source_' + name, path)
            module = importlib.util.module_from_spec(spec)
            spec.loader.exec_module(module)
            collector = module.build_collector(Collector, config)
        print(json.dumps(collector.collect(), ensure_ascii=False))
    except Exception as error:
        print(json.dumps({'error': str(error)[:2000], 'attempts': getattr(error, 'attempts', [])}))
        sys.exit(1)
