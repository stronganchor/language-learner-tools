// From the plugin root: node scripts/dragon-hatchery/previews.cjs
// Render stills from the real mesh library for devices without WebGL 2.
const path = require('node:path');
const fs = require('node:fs');
const root = path.resolve(__dirname,'../..');
const {chromium} = require(require.resolve('playwright',{paths:[path.join(root,'tests/e2e'),path.resolve('tests/e2e')]}));
const folder = path.join(root,'media/dragon-hatchery');

(async () => {
    const browser = await chromium.launch({args:['--enable-unsafe-swiftshader']});
    try {
        const page = await browser.newPage({viewport:{width:960,height:600}});
        page.on('pageerror',err=>console.error(err));
        page.on('console',log=>console.log(log.text().slice(0,220)));
        await page.route('https://hatchery.test/**',route=>{
            const file = new URL(route.request().url()).pathname;
            if (file==='/') return route.fulfill({body:'<!DOCTYPE html><body style="margin:0"></body>',contentType:'text/html'});
            if (!['/js/dragon-hatchery-scene.js','/js/vendor/three-0.180.0.module.js','/media/dragon-hatchery/hatchery.bin'].includes(file)) return route.abort();
            return route.fulfill({path:path.join(root,file)});
        });
        await page.goto('https://hatchery.test/');
        await page.addStyleTag({path:path.join(root,'css/dragon-hatchery.css')});
        await page.evaluate(async ()=>{
            const {createScene} = await import('/js/dragon-hatchery-scene.js');
            const bytes = await (await fetch('/media/dragon-hatchery/hatchery.bin')).arrayBuffer();
            const canvas = document.createElement('canvas');
            const dialog = document.createElement('dialog');
            dialog.className = 'll-dragon';
            dialog.style.outline = 'none';
            dialog.appendChild(canvas);
            document.body.appendChild(dialog);
            dialog.showModal();
            canvas.className='ll-dragon__sky';
            const layer = document.createElement('canvas');
            const scene = createScene(canvas,bytes), clear = createScene(layer,bytes,true);
            const item = (hits,x,y,width) => ({x,y,width,hits,age:10,lift:0});
            window.still = (index,hits) => {
                const row = [];
                row[index]=item(Math.min(3,hits),.5,hits===4 ? .57 : .524,.95);
                clear.draw(480,448,row,0,hits===4 ? 3 : 0,true);
                return layer.toDataURL('image/webp',.92);
            };
            window.background = () => scene.draw(960,600,[],0,0,true);
            window.preview = () => scene.draw(960,600,[item(1,.251,.58,.793),item(3,.706,.5,.95)],0,0,true);
            window.all = () => scene.draw(960,600,[0,1,2,3].map(i=>item(i,.125+i*.25,.5,.414)),0,0,true);
        });
        await page.evaluate(()=>window.preview());
        const file = path.join(root,'test-results/dragon-hatchery');
        fs.mkdirSync(file,{recursive:true});
        await page.screenshot({path:path.join(file,'preview.png')});
        await page.evaluate(()=>window.all());
        await page.screenshot({path:path.join(file,'stages.png')});
        if (process.argv.includes('--inspect')) return;
        async function saveScene(name) {
            const data = await page.screenshot();
            const encoded = await page.evaluate(async base64=>{
                const img = new Image();
                img.src='data:image/png;base64,' + base64;
                await img.decode();
                const canvas=document.createElement('canvas');
                canvas.width=img.width;
                canvas.height=img.height;
                canvas.getContext('2d').drawImage(img,0,0);
                return canvas.toDataURL('image/webp',.929);
            },data.toString('base64'));
            fs.writeFileSync(name,Buffer.from(encoded.split(',')[1],'base64'));
        }
        await page.evaluate(()=>window.preview());
        await saveScene(path.join(root,'media/game-preview-dragon-hatchery.webp'));
        await page.evaluate(()=>window.background());
        await saveScene(path.join(folder,'valley.webp'));
        for (let i=0;i<4;i++) for (let j=0;j<5;j++) {
            const data = await page.evaluate(([k,h])=>window.still(k,h),[i,j]);
            fs.writeFileSync(path.join(folder,i+'-'+j+'.webp'),Buffer.from(data.split(',')[1],'base64'));
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
