// Run a PHP CLI script inside php-wasm (no native PHP on this machine).
// The host directory is copied into the in-memory FS at /project.
// Only needed where PHP is not installed; with PHP just run `php tests/run.php`.
// Usage: node phprun.js <hostDir> <script under /project> [phpVersion] [args...]
const fs = require('fs');
const path = require('path');
const { loadNodeRuntime } = require('@php-wasm/node');
const { PHP, SupportedPHPVersionsList } = require('@php-wasm/universal');

function copyTree(php, hostDir, vDir) {
  php.mkdir(vDir);
  for (const ent of fs.readdirSync(hostDir, { withFileTypes: true })) {
    if (ent.name === '.git' || ent.name === 'node_modules' || ent.name === 'dist') continue;
    const h = path.join(hostDir, ent.name);
    const v = vDir + '/' + ent.name;
    if (ent.isDirectory()) copyTree(php, h, v);
    else php.writeFile(v, fs.readFileSync(h));
  }
}

(async () => {
  const [hostDir, script, version = '8.3', ...args] = process.argv.slice(2);
  if (version === 'list') { console.log(SupportedPHPVersionsList.join(' ')); return; }
  const php = new PHP(await loadNodeRuntime(version, { emscriptenOptions: { processId: 1 } }));
  copyTree(php, hostDir, '/project');
  php.chdir('/project');
  const res = await php.cli(['php', script, ...args]);
  process.stdout.write(await res.stdoutText);
  const err = await res.stderrText;
  if (err) process.stderr.write(err);
  const code = await res.exitCode;
  process.exit(code);
})().catch(e => { console.error(e); process.exit(99); });
