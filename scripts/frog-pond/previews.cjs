/* Run from the plugin directory after building pond.bin, with tests/e2e dependencies installed. */
const {chromium} = require(require.resolve('playwright',{paths:[__dirname+'/../../tests/e2e']}));
const path = require('node:path');
const fs = require('node:fs');
(async () => {
    const browser = await chromium.launch({args:['--use-angle=swiftshader','--enable-unsafe-swiftshader']});
    try {
        const page = await browser.newPage();
        await page.route('https://pond.test/**', route => {
            const file = new URL(route.request().url()).pathname.slice(1);
            if (!file) return route.fulfill({contentType:'text/html',body:'<!doctype html><canvas></canvas>'});
            if (file==='js/frog-pond-scene.js' || file==='media/frog-pond/pond.bin') {
                return route.fulfill({path:path.resolve(file)});
            }
            return route.abort();
        });
        await page.goto('https://pond.test/');
        await page.evaluate(async () => {
            const {frame,createScene} = await import('/js/frog-pond-scene.js');
            const canvas = document.querySelector('canvas');
            const scene = createScene(canvas,await (await fetch('/media/frog-pond/pond.bin')).arrayBuffer());
            window.paint = (width,height,cover,step,lost=false) => {
                canvas.width = width;
                canvas.height = height;
                const state = {step,count:6,lane:0,standing:0,jump:0,shore:0,miss:0,wrong:-1,won:step===7,
                    sinking:lost,lost,missed:new Set(step===0 || lost ? [0,1,2] : [])};
                const layout = frame(width,height,state,.58);
                if (cover) {
                    layout.rx = 3.97;
                    layout.ry = 3.36;
                    layout.cover = true;
                }
                scene.render(layout,state);
                if (canvas.getContext('webgl').isContextLost()) throw Error('Render context lost');
                return canvas.toDataURL('image/webp',.91).split(',')[1];
            };
        });
        for (const params of [
            ['game-preview-frog-pond', 960,600,true,2],
            ['frog-pond/wide', 1080,670,false,0],
            ['frog-pond/phone', 504,1008,false,0],
            ['frog-pond/lost', 800,620,false,2,true],
            ['frog-pond/bank', 800,620,false,7],
        ]) {
            const [file,...args] = params;
            const bytes = Buffer.from(await page.evaluate(a=>window.paint(...a),args),'base64');
            if (bytes.length<10000) throw Error('Empty frame');
            fs.writeFileSync('media/'+file+'.webp',bytes);
            console.log(file,bytes.length);
        }
    } finally {
        await browser.close();
    }
})();
