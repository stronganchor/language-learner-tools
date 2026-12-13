const {test,expect}=require('@playwright/test');
const path=require('node:path');
const root=path.resolve(__dirname,'../../..');
const host='https://commands.test/';
test.use({
    video:'off', viewport:{width:390,height:844}, contextOptions:{reducedMotion:'reduce'},
    launchOptions:{args:['--use-angle=swiftshader','--enable-unsafe-swiftshader']},
});

test('Do What I Say plays real cues, retries, both first-person chapters, replay and exit', async ({page})=>{
    test.setTimeout(120000);
    const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    await page.route(host+'**',r=>{
        const name=new URL(r.request().url()).pathname.slice(1);
        if(/^(js|media|css)\//.test(name))return r.fulfill({path:path.join(root,name)});
        return r.fulfill({contentType:'text/html',body:'<link rel="stylesheet" href="/css/do-what-i-say.css"><script src="/js/do-what-i-say.js"></script>'});
    });
    await page.goto(host);
    await page.evaluate(base=>{
        // Observe the actual audio buffers passed to Web Audio. The game does
        // not expose the answer, even in its DOM or accessibility labels.
        const urls=new WeakMap(), buffers=new WeakMap();
        const read=Response.prototype.arrayBuffer;
        Response.prototype.arrayBuffer=async function() {
            const b=await read.call(this);urls.set(b,this.url);return b;
        };
        const decode=AudioContext.prototype.decodeAudioData;
        AudioContext.prototype.decodeAudioData=async function(b) {
            const a=await decode.call(this,b);buffers.set(a,urls.get(b));return a;
        };
        window.heard=[];
        const start=AudioBufferSourceNode.prototype.start;
        AudioBufferSourceNode.prototype.start=function(...args) {
            const url=buffers.get(this.buffer);
            if(url)window.heard.push(new URL(url).pathname.split('/').pop().split('.')[0]);
            return start.apply(this,args);
        };
        LLDoWhatISay.open({assets:{base,version:'test'},text:new Proxy({title:'Do What I Say'},{get:(o,k)=>o[k]||k})});
    },host);
    const game=page.locator('.ll-say');
    const play=game.locator('.ll-say-start');
    const check=async n=>expect(game).toHaveAttribute('data-mode',n,{timeout:15000});
    const cue=()=>page.evaluate(()=>window.heard.at(-1));
    const choose=async (id,verb)=>{
        await game.locator('[data-object="'+id+'"]').click();
        await game.locator('[data-verb="'+verb+'"]').click();
    };
    await check('ready');
    await play.click();
    const first=await cue();
    await game.locator('.ll-say-voice').click();
    expect(await cue()).toBe(first);
    await choose(first.split('-')[0],'down');
    await check('turn');
    expect(await cue()).toBe(first);
    await expect(game.locator('.ll-say-done')).toHaveCount(0);
    const used=new Set();
    for (const [part,size] of [10,7].entries()) {
        for(let i=0;i<size;i++) {
            await check('turn');
            await expect(game.locator('.ll-say-done')).toHaveCount(i);
            const name=await cue();
            used.add(name);
            if(!part && !i) {
                const toy=game.locator('[data-object="'+name.split('-')[0]+'"]');
                const pos=await toy.boundingBox();
                await page.mouse.move(pos.x+pos.width/2,pos.y+pos.height/2);
                await page.mouse.down();
                await page.mouse.move(pos.x+pos.width/2,pos.y-45,{steps:3});
                await page.mouse.up();
            } else await choose(...name.split('-'));
            await expect(game.locator('.ll-say-done')).toHaveCount(i+1);
        }
        if(!part) {
            await check('between');
            await page.setViewportSize({width:1024,height:650});
            await play.click();
        }
    }
    expect(used.size).toBe(16);
    await check('won');await play.click();await check('turn');
    await game.locator('.ll-say-exit').click();
    await expect(game).toHaveCount(0);
    expect(errors).toEqual([]);
});
