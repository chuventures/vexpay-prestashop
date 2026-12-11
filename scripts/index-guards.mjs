#!/usr/bin/env node
// Puts PrestaShop's index.php guard in every folder of the module (the Addons validator wants one
// in each). Run after adding a folder: node packages/vexpay/plugin-prestashop/scripts/index-guards.mjs [--check]
import { existsSync, readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../vexpay/', import.meta.url));
const GUARD = `<?php

/**
 * VEX Pay for PrestaShop
 *
 * @author    Chu Capital, C.A.
 * @copyright Chu Capital, C.A.
 * @license   https://opensource.org/licenses/MIT MIT License
 */
header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Location: ../');
exit;
`;

const check = process.argv.includes('--check');
const missing = [];
function walk(dir, isRoot) {
  const file = join(dir, 'index.php');
  // The module root's index.php is the same guard.
  if (!existsSync(file) || readFileSync(file, 'utf8') !== GUARD) {
    if (check) missing.push(file);
    else writeFileSync(file, GUARD);
  }
  for (const entry of readdirSync(dir)) {
    const p = join(dir, entry);
    if (statSync(p).isDirectory()) walk(p, false);
  }
}
walk(root, true);
if (check && missing.length) {
  console.error(`index.php guard missing or changed:\n  ${missing.join('\n  ')}`);
  process.exit(1);
}
