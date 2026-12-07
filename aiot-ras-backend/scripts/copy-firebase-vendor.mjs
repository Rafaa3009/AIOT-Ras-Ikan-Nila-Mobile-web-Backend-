// Menyalin SDK Firebase compat ke public agar service worker dapat memuatnya
// lewat importScripts tanpa CDN. Berkas hasil salinan tidak di-commit.
import { copyFile, mkdir } from 'node:fs/promises';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const source = resolve(root, 'node_modules/firebase');
const target = resolve(root, 'public/vendor/firebase');

const files = [
    'firebase-app-compat.js',
    'firebase-messaging-compat.js',
];

await mkdir(target, { recursive: true });

for (const file of files) {
    await copyFile(resolve(source, file), resolve(target, file));
}

console.log(`SDK Firebase disalin ke ${target}`);
