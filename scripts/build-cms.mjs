/* Builds the files of the CMS screens into resources/cms/dist/ (served to signed-in users only):
   cms.css (Tailwind plus the Satoshi font), icons.js, app.js, the font and the logo.
   The scripts are separate files, not inline, so the page can forbid inline scripts altogether. */
import { execFileSync } from 'node:child_process';
import { copyFileSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

const root = join(import.meta.dirname, '..');
const cms = (...p) => join(root, 'resources/cms', ...p);

mkdirSync(cms('dist'), { recursive: true });
execFileSync(join(root, 'node_modules/.bin/tailwindcss'), ['-i', cms('src/cms.css'), '-o', cms('dist/cms.css'), '--minify'], { cwd: root, stdio: 'inherit' });
const face = "@font-face{font-family:'Satoshi';src:url(/admin/assets/Satoshi-Variable.woff2) format('woff2');font-weight:300 900;font-style:normal;font-display:swap}";
writeFileSync(cms('dist/cms.css'), face + readFileSync(cms('dist/cms.css'), 'utf8'));
copyFileSync(cms('fonts/Satoshi-Variable.woff2'), cms('dist/Satoshi-Variable.woff2'));
copyFileSync(cms('images/parvis-logo.svg'), cms('dist/parvis-logo.svg'));

/* The screens were written as <script> blocks; the file wants the code alone. */
for (const [source, out] of [['Icons.html', 'icons.js'], ['App.html', 'app.js']]) {
  const match = readFileSync(cms('ui', source), 'utf8').match(/<script>([\s\S]*)<\/script>/);
  if (!match) throw new Error(`${source} has no script block.`);
  writeFileSync(cms('dist', out), match[1].trim() + '\n');
}
rmSync(cms('dist/.DS_Store'), { force: true });
console.log('resources/cms/dist/: cms.css, app.js, icons.js, font, logo');
