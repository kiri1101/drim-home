import { build } from 'esbuild';
import { fileURLToPath } from 'node:url';

const path = file => fileURLToPath(new URL(file, import.meta.url));

await build({ entryPoints: [path('main.js')], bundle: true, minify: true, format: 'esm', target: 'es2022', legalComments: 'eof', outfile: path('../../public/home/house.min.js') });
