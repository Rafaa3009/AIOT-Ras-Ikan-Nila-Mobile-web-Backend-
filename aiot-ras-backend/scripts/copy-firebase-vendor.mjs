// Menyalin SDK Firebase compat ke public agar service worker dapat memuatnya
// lewat importScripts tanpa CDN. Berkas hasil salinan tidak di-commit.
//
// Skrip ini juga memastikan kedua berkas berasal dari paket `firebase` yang
// sama dan versi yang tertanam di dalamnya cocok dengan paket @firebase/*
// yang terpasang (app-compat + messaging-compat satu set).
import { copyFile, mkdir, readFile } from 'node:fs/promises';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const source = resolve(root, 'node_modules/firebase');
const target = resolve(root, 'public/vendor/firebase');

const files = [
    'firebase-app-compat.js',
    'firebase-messaging-compat.js',
];

const readJson = async (path) => JSON.parse(await readFile(path, 'utf8'));

const firebasePackage = await readJson(resolve(source, 'package.json'));
const appCompatPackage = await readJson(resolve(root, 'node_modules/@firebase/app-compat/package.json'));
const messagingCompatPackage = await readJson(resolve(root, 'node_modules/@firebase/messaging-compat/package.json'));

const appSource = await readFile(resolve(source, 'firebase-app-compat.js'), 'utf8');
const messagingSource = await readFile(resolve(source, 'firebase-messaging-compat.js'), 'utf8');

const embeddedAppCompat = appSource.match(/@firebase\/app-compat","([^"]+)"/)?.[1];
const embeddedMessagingCompat = messagingSource.match(/@firebase\/messaging-compat","([^"]+)"/)?.[1];

if (!/registerVersion\("firebase","[^"]+"/.test(appSource)) {
    throw new Error('firebase-app-compat.js tidak memuat penanda versi Firebase.');
}

if (embeddedAppCompat !== appCompatPackage.version) {
    throw new Error(
        `SDK compat tidak konsisten: firebase-app-compat.js memuat @firebase/app-compat ${embeddedAppCompat ?? '(tidak ditemukan)'}, `
        + `sedangkan paket terpasang ${appCompatPackage.version}.`
    );
}

if (embeddedMessagingCompat !== messagingCompatPackage.version) {
    throw new Error(
        `SDK compat tidak konsisten: firebase-messaging-compat.js memuat @firebase/messaging-compat ${embeddedMessagingCompat ?? '(tidak ditemukan)'}, `
        + `sedangkan paket terpasang ${messagingCompatPackage.version}.`
    );
}

await mkdir(target, { recursive: true });

for (const file of files) {
    await copyFile(resolve(source, file), resolve(target, file));
}

console.log(
    `SDK Firebase ${firebasePackage.version} (app-compat ${embeddedAppCompat}, `
    + `messaging-compat ${embeddedMessagingCompat}) disalin ke ${target}`
);
