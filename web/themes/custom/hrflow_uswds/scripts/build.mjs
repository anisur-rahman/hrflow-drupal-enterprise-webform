// Compiles the USWDS theme Sass and copies the runtime assets it needs.
// Output is committed so Drupal needs no Node toolchain at runtime.
import { compile } from 'sass';
import { cpSync, mkdirSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const uswds = join(root, 'node_modules/@uswds/uswds');
const assets = join(root, 'assets/uswds');

const result = compile(join(root, 'src/scss/uswds-theme.scss'), {
  loadPaths: [join(uswds, 'packages')],
  style: 'compressed',
  quietDeps: true,
  silenceDeprecations: ['import', 'global-builtin', 'mixed-decls'],
});
mkdirSync(join(root, 'css'), { recursive: true });
writeFileSync(join(root, 'css/uswds-theme.css'), result.css + '\n');

rmSync(assets, { recursive: true, force: true });
mkdirSync(join(assets, 'img'), { recursive: true });
mkdirSync(join(assets, 'fonts/public-sans'), { recursive: true });
mkdirSync(join(assets, 'js'), { recursive: true });

const img = join(uswds, 'dist/img');
for (const file of readdirSync(img)) {
  if (/\.(svg|png)$/.test(file) && !file.startsWith('hero') && file !== 'sprite.svg') {
    cpSync(join(img, file), join(assets, 'img', file));
  }
}
cpSync(join(img, 'usa-icons'), join(assets, 'img/usa-icons'), { recursive: true });
cpSync(join(img, 'usa-icons-bg'), join(assets, 'img/usa-icons-bg'), { recursive: true });
const fonts = join(uswds, 'dist/fonts/public-sans');
for (const file of readdirSync(fonts)) {
  if (file.endsWith('.woff2')) {
    cpSync(join(fonts, file), join(assets, 'fonts/public-sans', file));
  }
}
cpSync(join(uswds, 'dist/js/uswds.min.js'), join(assets, 'js/uswds.min.js'));
cpSync(join(uswds, 'LICENSE.md'), join(assets, 'LICENSE.md'));
console.log(`Built css/uswds-theme.css (${(result.css.length / 1024).toFixed(1)} KB) and copied USWDS assets.`);
