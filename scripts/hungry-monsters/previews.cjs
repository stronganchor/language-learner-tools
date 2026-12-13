/* Run from plugin root with Playwright installed under tests/e2e.
 * Capture the actual WebGL scene for the fallback and the public game card.
 * Pass the Bingöl Merkez apple lesson image (word 4755) for the plate artwork.
 */
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require(require.resolve('playwright',{paths:[path.join(process.cwd(),'tests/e2e'),path.join(process.cwd(),'../../tests/e2e')]}));
const out = path.resolve('media/hungry-monsters');
const test = path.resolve('test-results/hungry-monsters');
fs.mkdirSync(test,{recursive:true});
(async()=>{
    const browser=await chromium.launch({args:['--use-angle=swiftshader','--enable-unsafe-swiftshader']});
    try {
        const page=await browser.newPage();
        const errors=[];
        page.on('console',msg=>{if(msg.type()==='error') errors.push(msg.text());});
        page.on('pageerror',err=>errors.push(String(err)));
        await page.route('https://monsters.test/**',route=>{
            const file=new URL(route.request().url()).pathname.slice(1);
            if(!file) return route.fulfill({contentType:'text/html',body:'<!doctype html><style>*{margin:0}canvas{display:block;width:100vw;height:100vh}</style><canvas></canvas>'});
            if(['js/hungry-monsters-scene.js','js/vendor/three-0.180.0.module.js','css/hungry-monsters.css','media/hungry-monsters/meadow.bin'].includes(file)){
                return route.fulfill({path:path.resolve(file)});
            }
            if(file==='picture.webp' && process.argv[2]) return route.fulfill({path:path.resolve(process.argv[2])});
            return route.abort();
        });
        await page.goto('https://monsters.test/');
        await page.evaluate(async()=>{
            const {createScene}=await import('./js/hungry-monsters-scene.js');
            const canvas=document.querySelector('canvas');
            const scene=await createScene(canvas,{assets:'/'});
            window.frame=([time,state])=>{
                scene.resize();
                if (state.phase==='present') scene.render(time-400,state);
                scene.render(time,state);
                return [canvas.toDataURL('image/webp',.92).split(',')[1],scene.bounds('masculine'),scene.bounds('feminine')];
            };
        });
        async function save(file,w,h,time,state={phase:'ready'}) {
            await page.setViewportSize({width:w,height:h});
            const [webp,...areas]=await page.evaluate(args=>window.frame(args),[time,state]);
            if(errors.length) throw Error(errors.join('\n'));
            const buf=Buffer.from(webp,'base64');
            if(buf.length<7000) throw Error('Empty frame');
            fs.writeFileSync(file,buf);
            console.log(path.basename(file),buf.length,areas.map(box=>[box.left,box.top,box.width,box.height,box.mouthX,box.mouthY].map(Math.round)));
        }
        for (const [name,w,h] of [['wide',1200,750],['tall',550,1000]]) {
            for (const gender of ['masculine','feminine']) {
                await save(out+'/'+name+'-'+gender+'.webp',w,h,1700,{phase:'present',gender});
            }
        }
        if (process.argv.includes('--pointing')) return;
        await save(out+'/wide.webp',1200,750,0);
        await save(out+'/tall.webp',550,1000,0);
        if(process.argv.includes('--inspect')){
            await save(test+'/mouth.webp',1000,625,1120,{phase:'laugh',gender:'masculine',voiceTime:.31});
            await save(test+'/laugh.webp',1000,625,1220,{phase:'laugh',gender:'masculine',voiceTime:.47});
            await save(test+'/spit.webp',960,600,1520,{phase:'spit',gender:'feminine'});
            await save(test+'/approach.webp',1000,625,1600,{phase:'eating',gender:'masculine'});
            await save(test+'/bite.webp',1000,625,1800,{phase:'eating',gender:'masculine'});
            await save(test+'/tablet.webp',768,768,2700);
            await save(test+'/phone.webp',390,844,2400);
            await save(test+'/landscape.webp',844,390,600);
        }
        if(process.argv[2] && !process.argv[2].startsWith('--')){
            await page.setViewportSize({width:800,height:500});
            await page.addStyleTag({url:'/css/hungry-monsters.css'});
            await page.evaluate(async()=>{
                const dialog=document.createElement('dialog');
                dialog.className='ll-hungry';
                dialog.dataset.state='ready';
                dialog.dataset.renderer='webgl';
                dialog.innerHTML='<div class="ll-hungry__scene"><div class="ll-hungry__tray"><button data-monsters-replay><span class="ll-hungry__card"><img src="/picture.webp"></span></button></div></div>';
                document.body.append(dialog);
                const canvas=document.querySelector('canvas');
                canvas.className='ll-hungry__world';
                dialog.prepend(canvas);
                dialog.showModal();
                dialog.querySelector('button').blur();
                await dialog.querySelector('img').decode();
                window.frame([0,{phase:'ready'}]);
            });
            const client=await page.context().newCDPSession(page);
            const image=await client.send('Page.captureScreenshot',{format:'webp',quality:91});
            fs.writeFileSync('media/game-preview-hungry-monsters-apple.webp',Buffer.from(image.data,'base64'));
        }
    } finally {await browser.close();}
})();
