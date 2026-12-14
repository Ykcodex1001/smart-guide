// Renders the demo catalog photos from the demo furniture models.
//
//   php artisan demo:export-models /tmp/demo-models
//   php artisan serve   (in another terminal)
//   node tools/render-demo-images.mjs /tmp/demo-models [http://localhost:8000]
//
// Writes database/seeders/demo/products/<key>.jpg and <key>-2.jpg, and
// database/seeders/demo/stores/<key>-logo.png and <key>-cover.jpg.
// Needs Playwright with Chromium.
import { createRequire } from 'node:module';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const [modelsDir, host = 'http://localhost:8000'] = process.argv.slice(2);
if (!modelsDir) { console.error('usage: node tools/render-demo-images.mjs <models-dir> [host]'); process.exit(1); }

const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const out = path.join(root, 'database/seeders/demo');
const manifest = JSON.parse(fs.readFileSync(path.join(modelsDir, 'manifest.json'), 'utf8'));
const save = (file, dataUrl) => fs.writeFileSync(path.join(out, file), Buffer.from(dataUrl.split(',')[1], 'base64'));

const browser = await chromium.launch({ args: ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
const page = await browser.newPage();
await page.route('**/__demo/*.glb', (route) => route.fulfill({
  body: fs.readFileSync(path.join(modelsDir, path.basename(new URL(route.request().url()).pathname))),
  contentType: 'model/gltf-binary',
}));
await page.goto(`${host}/viewer/studio.html`);
await page.waitForFunction(() => window.studioReady);
const url = (key) => `${host}/__demo/${key}.glb`;

for (const p of manifest.products) {
  save(`products/${p.key}.jpg`, await page.evaluate((u) => window.renderModels([u], { angle: 0.62 }), url(p.key)));
  save(`products/${p.key}-2.jpg`, await page.evaluate((u) => window.renderModels([u], { angle: -0.35 }), url(p.key)));
  console.log('product', p.key);
}
for (const s of manifest.stores) {
  save(`stores/${s.key}-logo.png`, await page.evaluate(([t, c]) => window.renderLogo(t, c), [s.logo, s.color]));
  const urls = s.products.slice(0, 4).map(url);
  save(`stores/${s.key}-cover.jpg`, await page.evaluate((u) => window.renderModels(u, { width: 1200, height: 500, angle: 0.35, spacing: 0.35 }), urls));
  console.log('store', s.key);
}
await browser.close();
