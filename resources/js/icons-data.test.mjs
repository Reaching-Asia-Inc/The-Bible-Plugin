import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync, readdirSync} from 'node:fs';
import {join, dirname} from 'node:path';
import {fileURLToPath} from 'node:url';
import {ICONS} from './icons-data.js';

const root = dirname(fileURLToPath(import.meta.url));

const sources = (dir) => readdirSync(dir, {withFileTypes: true}).flatMap((entry) => {
    const path = join(dir, entry.name);
    if (entry.isDirectory()) return sources(path);
    return entry.name.endsWith('.js') && !entry.name.startsWith('icons') ? [path] : [];
});

test('every <iconify-icon> the reader uses is bundled, so none is fetched from api.iconify.design', () => {
    const used = new Set();
    for (const file of sources(root)) {
        const code = readFileSync(file, 'utf8');
        // icon="mdi:translate" and icon="${"ic:round-fullscreen"}"
        for (const match of code.matchAll(/<iconify-icon[^>]*?\sicon="(?:\$\{")?([a-z0-9-]+:[a-z0-9-]+)/gs)) {
            used.add(match[1]);
        }
    }

    assert.ok(used.size >= 5, `found only ${used.size} icons; has the markup changed?`);
    for (const name of used) {
        assert.ok(ICONS[name], `${name} is used but not in icons-data.js`);
    }
});

test('bundled icons are plain SVG bodies', () => {
    for (const [name, body] of Object.entries(ICONS)) {
        assert.match(body, /^<path fill="currentColor" d="[^"<>]+"\/>$/, name);
    }
});
