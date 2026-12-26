// Render the WebGL rig into short loops for players without WebGL 2.
// Run from the plugin root with Playwright, Chromium and FFmpeg (libwebp_anim).
const path = require('node:path');
const fs = require('node:fs');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const {chromium} = require(require.resolve('playwright', {paths: [path.join(root, 'tests/e2e')]}));
const folder = path.join(root, 'media/dragon-hatchery');
const output = path.join(root, 'test-results/hatchery-motion');
const inspect = process.argv.includes('--inspect');

function encode(frames, fps, file) {
    const result = spawnSync('ffmpeg', [
        '-y', '-hide_banner', '-loglevel', 'error', '-f', 'image2pipe', '-framerate', String(fps),
        '-vcodec', 'png', '-i', '-', '-pix_fmt', 'bgra', '-c:v', 'libwebp_anim', '-quality', '71',
        '-compression_level', '5', '-loop', '0', file
    ], {input: Buffer.concat(frames)});
    if (result.error) throw result.error;
    if (result.status !== 0) throw Error(result.stderr.toString());
    const data = fs.readFileSync(file);
    if (!data.includes('ANIM') || !data.includes('ANMF')) throw Error('Missing animation: ' + file);
    return data.length;
}

(async () => {
    fs.mkdirSync(output, {recursive: true});
    const browser = await chromium.launch({args: ['--enable-unsafe-swiftshader']});
    try {
        const page = await browser.newPage();
        const files = ['/js/dragon-hatchery-scene.js', '/js/vendor/three-0.180.0.module.js', '/media/dragon-hatchery/hatchery.bin'];
        await page.route('https://hatchery.test/**', route => {
            const file = new URL(route.request().url()).pathname;
            if (file === '/') return route.fulfill({body: '<!doctype html><canvas></canvas>', contentType: 'text/html'});
            if (!files.includes(file)) return route.abort();
            return route.fulfill({path: path.join(root, file)});
        });
        await page.goto('https://hatchery.test/');
        await page.evaluate(async () => {
            const {createScene} = await import('/js/dragon-hatchery-scene.js');
            const bytes = await (await fetch('/media/dragon-hatchery/hatchery.bin')).arrayBuffer();
            const canvas = document.querySelector('canvas');
            const scene = createScene(canvas, bytes, true);
            const output = document.createElement('canvas');
            output.width = 240;
            output.height = 224;
            const context = output.getContext('2d');
            context.imageSmoothingQuality = 'high';
            window.renderFrame = (index, stage, time) => {
                const row = [];
                // Keep room above the horns for the head tilt and wing strokes.
                row[index] = {hits: Math.min(stage, 3), x: .5, y: stage === 4 ? .57 : .524, width: .95, age: 10, lift: 0};
                scene.draw(480, 448, row, time, stage === 4 ? 3.5 : 0);
                context.clearRect(0, 0, 240, 224);
                context.drawImage(canvas, 0, 0, 240, 224);
                return output.toDataURL('image/png').split(',')[1];
            };
        });
        const loops = [];
        let total = 0;
        for (let i = 0; i < (inspect ? 1 : 4); ++i) {
            for (let stage = 0; stage <= 4; ++stage) {
                const fps = stage === 4 ? 16 : 10;
                const count = stage === 4 ? fps : 2 * fps;
                const frames = [];
                const name = i + '-' + stage + '-motion.webp';
                for (let n = 0; n < count; ++n) {
                    const data = await page.evaluate(args => window.renderFrame(...args), [i, stage, n / fps]);
                    const frame = Buffer.from(data, 'base64');
                    if (inspect) fs.writeFileSync(path.join(output, stage + '-' + n + '.png'), frame);
                    frames.push(frame);
                }
                const size = encode(frames, fps, path.join(output, name));
                loops.push(name);
                total += size;
                console.log(name, size);
            }
        }
        console.log(total, 'bytes');
        if (!inspect) {
            for (const name of loops) fs.copyFileSync(path.join(output, name), path.join(folder, name));
        }
    } finally {
        await browser.close();
    }
})().catch(error => {console.error(error); process.exitCode = 1;});
