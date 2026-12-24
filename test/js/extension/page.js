// Writes the test page with the scripts of an extension loaded like ScriptController sends them: before the
// script that draws. Usage: node page.js <folder of the extension>, see frontend.sh.
const fs = require('fs');
const path = require('path');

const extension = process.argv[2];
const info = fs.readFileSync(path.join(extension, 'module.info'), 'utf8');
const name = /^Module:\s*(\w+)/m.exec(info)?.[1];
if (! name) {
  throw new Error('module.info of the extension names no module');
}

const dir = path.join(extension, 'public', 'js');
const files = fs.readdirSync(dir).filter(file => file.endsWith('.js')).sort();
const names = files.map(file => `${name}/${file.slice(0, -3)}`);
const scripts = [
  ...files.map(file => `  <script src="file://${path.join(dir, file)}" data-module="${name}"></script>`),
  // Each plan the tests draw runs them, see draw() in plan.js
  `  <script>window.EXTENSION_SCRIPTS = ${JSON.stringify(names)};</script>`
];
const here = 'file://' + path.join(__dirname, '..') + '/';
const page = fs.readFileSync(path.join(__dirname, '..', 'plan.html'), 'utf8')
  // The page is not next to what it loads anymore
  .replace(/(src|href)="(?!file:)/g, `$1="${here}`)
  .replace(/^.*<!-- The scripts of an extension under test -->.*$/m, scripts.join('\n'));
process.stdout.write(page);
