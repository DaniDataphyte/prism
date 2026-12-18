"""Ordinary, isolated Chromium rendering for configured public sources."""
from playwright.sync_api import sync_playwright, TimeoutError as BrowserTimeout


class BrowserFetcher:
    def __init__(self, validate_url, asset_hosts=()):
        self.validate_url = validate_url
        self.asset_hosts = set(asset_hosts)
        self.driver = self.browser = self.context = None

    def fetch(self, url):
        if self.driver is None:
            self.driver = sync_playwright().start()
            self.browser = self.driver.chromium.launch(headless=True)
            self.context = self.browser.new_context(accept_downloads=False, service_workers='block')
        page = self.context.new_page()
        status = {'code': None}

        def guard(route):
            request = route.request
            try:
                top = request.is_navigation_request() and request.frame == page.main_frame
                self.validate_url(request.url, extra_hosts=() if top else self.asset_hosts)
                if request.resource_type in {'image', 'media', 'font'}:
                    route.abort()
                else:
                    route.continue_()
            except Exception:
                route.abort()

        def response_seen(response):
            if response.request.is_navigation_request() and response.frame == page.main_frame:
                status['code'] = response.status

        page.route('**/*', guard)
        page.on('response', response_seen)
        try:
            response = page.goto(url, wait_until='domcontentloaded', timeout=25000)
            # Give ordinary client rendering time to finish; no challenge solving or stealth.
            try:
                page.wait_for_load_state('networkidle', timeout=2500)
            except BrowserTimeout:
                pass
            title = page.title().lower()
            if 'just a moment' in title or 'attention required' in title:
                raise ValueError('Website browser challenge remains; publisher access or manual review is needed')
            if status['code'] is None or status['code'] >= 400:
                raise ValueError('Browser request failed with HTTP ' + str(status['code']))
            self.validate_url(page.url)
            content_type = response.headers.get('content-type', '') if response else ''
            data = response.body() if 'text/plain' in content_type or 'xml' in content_type else page.content().encode()
            if len(data) > 3_000_000:
                raise ValueError('Browser response exceeds the collection size limit')
            return data
        finally:
            page.close()

    def close(self):
        if self.context:
            self.context.close()
        if self.browser:
            self.browser.close()
        if self.driver:
            self.driver.stop()
