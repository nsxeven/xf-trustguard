// Lint every PHP file under a directory with `php -l` inside php-wasm.
// Usage: node phplint.js <projectDir> <phpVersion>
const fs = require('fs');
const path = require('path');
const { loadNodeRuntime } = require('@php-wasm/node');
const { PHP } = require('@php-wasm/universal');

function walk(dir, out = []) {
  for (const ent of fs.readdirSync(dir, { withFileTypes: true })) {
    if (['.git', 'node_modules', 'dist'].includes(ent.name)) continue;
    const p = path.join(dir, ent.name);
    if (ent.isDirectory()) walk(p, out); else if (p.endsWith('.php')) out.push(p);
  }
  return out;
}

(async () => {
  const [root, version = '8.3'] = process.argv.slice(2);
  const files = walk(root);
  let ok = 0; const bad = [];
  for (const file of files) {
    const php = new PHP(await loadNodeRuntime(version, { emscriptenOptions: { processId: 1 } }));
    php.writeFile('/lint.php', fs.readFileSync(file));
    const res = await php.cli(['php', '-l', '/lint.php']);
    const out = (await res.stdoutText) + (await res.stderrText);
    const code = await res.exitCode;
    if (code === 0 && out.includes('No syntax errors')) ok++;
    else bad.push(path.relative(root, file) + ': ' + out.trim());
    php.exit();
  }
  console.log(`PHP ${version}: ${ok}/${files.length} files passed php -l`);
  bad.forEach(b => console.log('  ' + b));
  process.exit(bad.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(99); });
