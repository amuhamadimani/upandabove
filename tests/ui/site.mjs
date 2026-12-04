import { existsSync, readFileSync } from 'node:fs';

/* The website's approved home page (tests/fixtures/site) with the built styles, scripts and pictures. */
const root = new URL('../../', import.meta.url);
const TYPES = { js: 'text/javascript', css: 'text/css', webp: 'image/webp', svg: 'image/svg+xml', png: 'image/png' };

export async function openHome(page, path = '/') {
  await page.route('**/*', (route) => {
    const url = new URL(route.request().url());
    if (url.host !== 'site.test') return route.abort();
    if (url.pathname === '/') return route.fulfill({ contentType: 'text/html', body: readFileSync(new URL('tests/fixtures/site/index.html', root)) });
    const file = new URL(`public${url.pathname}`, root);
    if (!existsSync(file)) return route.fulfill({ status: 404, body: '' });
    return route.fulfill({ contentType: TYPES[url.pathname.split('.').pop()] || 'application/octet-stream', body: readFileSync(file) });
  });
  await page.goto(`http://site.test${path}`);
}
