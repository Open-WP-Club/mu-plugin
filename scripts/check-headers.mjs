import fs from 'node:fs';
import path from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', 'mu-plugins');
const skipped = new Set(['index.php']);
const required = ['Plugin Name', 'Description', 'Requires at least', 'Requires PHP', 'Version', 'License'];
const errors = [];

function walk(directory) {
  for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
    const full = path.join(directory, entry.name);
    if (entry.isDirectory()) walk(full);
    else if (entry.name.endsWith('.php') && !skipped.has(entry.name)) check(full);
  }
}

function check(file) {
  const rel = path.relative(path.dirname(root), file);
  const content = fs.readFileSync(file, 'utf8');
  const header = content.match(/^\s*<\?php\s*\/\*\*([\s\S]*?)\*\//u)?.[1] ?? '';
  const fail = (message) => errors.push(`${rel}: ${message}`);

  for (const field of required) {
    if (!new RegExp(`${field}:\\s*\\S`, 'iu').test(header)) fail(`missing "${field}" header`);
  }

  const version = header.match(/Version:\s*(\S*)/iu)?.[1];
  if (version !== undefined && !/^\d+\.\d+\.\d+$/u.test(version)) fail(`invalid version "${version}"`);

  const license = header.match(/License:\s*(.+)$/imu)?.[1].trim();
  if (license && license !== 'Apache-2.0') fail(`license is "${license}", expected Apache-2.0`);

  if (!/defined\(\s*'ABSPATH'\s*\)/u.test(content)) fail('no ABSPATH guard');
}

walk(root);

if (errors.length) {
  console.error(errors.join('\n'));
  process.exit(1);
}
console.log('All plugin headers are valid.');
