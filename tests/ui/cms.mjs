import { readFileSync } from 'node:fs';

const root = new URL('../../', import.meta.url);
const file = (path) => readFileSync(new URL(path, root));
const TYPES = { 'app.js': 'text/javascript', 'icons.js': 'text/javascript', 'cms.css': 'text/css', 'Satoshi-Variable.woff2': 'font/woff2', 'parvis-logo.svg': 'image/svg+xml' };

/* Opens the CMS at a made-up address and answers its requests. Returns the saves it sends;
   `.calls` also lists every change it asks for. */
export async function openCms(page, hash) {
  const data = JSON.parse(file('tests/fixtures/worker-responses.json')).getData;
  const saves = [];
  saves.calls = [];
  await page.route('**/*', async (route) => {
    const { pathname } = new URL(route.request().url());
    if (pathname === '/admin') {
      const body = file('resources/views/admin/shell.blade.php').toString().replace(/\{\{--[\s\S]*?--\}\}/g, '').replace('{{ csrf_token() }}', 'test-token');
      return route.fulfill({ contentType: 'text/html', body });
    }
    const asset = pathname.replace('/admin/assets/', '');
    if (TYPES[asset]) return route.fulfill({ contentType: TYPES[asset], body: file(`resources/cms/dist/${asset}`) });
    if (pathname === '/admin/api/getData') return route.fulfill({ json: { value: data } });
    if (pathname === '/admin/api/uploadImage') {
      const args = route.request().postDataJSON().args;
      saves.calls.push({ action: 'uploadImage', args: args.slice(0, 3) });
      return route.fulfill({ json: { value: { id: 'aaaaaaaaaaaaaaaa', name: args[1] } } });
    }
    if (pathname === '/admin/api/replaceClientLogo') {
      const [id, logo] = route.request().postDataJSON().args;
      saves.calls.push({ action: 'replaceClientLogo', args: [id, logo] });
      data.clients = data.clients.map((c) => (c.id === id ? { ...c, logo } : c));
      return route.fulfill({ json: { value: { data } } });
    }
    if (pathname === '/admin/api/uploadVideo') {
      const name = /filename="([^"]+)"/.exec(route.request().postDataBuffer()?.toString('latin1') || '')?.[1] || 'clip.mp4';
      saves.calls.push({ action: 'uploadVideo', args: [name] });
      await new Promise((resolve) => setTimeout(resolve, 600)); // compressing takes a while
      if (name === 'long.mp4') return route.fulfill({ status: 400, json: { error: 'Videos can be 30 seconds at most. This one is 41 seconds.' } });
      return route.fulfill({ json: { value: { id: 'bbbbbbbbbbbbbbbb', name, seconds: 12.4, bytes: 3250585 } } });
    }
    if (pathname === '/admin/api/saveWork') {
      const [input] = route.request().postDataJSON().args;
      saves.push(input);
      const id = input.id || 'W099';
      const work = { ...(data.works.find((w) => w.id === id) || { order: 99 }), ...input, id, scope: input.scope.join(',') };
      data.works = [...data.works.filter((w) => w.id !== id), work].sort((a, b) => a.order - b.order);
      data.gallery = [...data.gallery.filter((g) => g.work_id !== id), ...input.gallery.map((g, i) => ({ ...g, work_id: id, order: i + 1 }))];
      return route.fulfill({ json: { value: { data, id } } });
    }
    return route.fulfill({ status: 404, body: '' });
  });
  await page.goto(`http://cms.test/admin${hash}`);
  return saves;
}
