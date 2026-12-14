const {test,expect}=require('@playwright/test');
const path=require('node:path');
const root=path.resolve(__dirname,'../../..');
const host='https://commands.test/';
test.use({
    video:'off', hasTouch:true, viewport:{width:390,height:844}, contextOptions:{reducedMotion:'reduce'},
    launchOptions:{args:['--use-angle=swiftshader','--enable-unsafe-swiftshader']},
});

test('Do What I Say starts on load and accepts taps, swipes and drags through every scene', async ({page})=>{
    test.setTimeout(280000);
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
    const check=async n=>expect(game).toHaveAttribute('data-mode',n,{timeout:30000});
    const cue=()=>page.evaluate(()=>window.heard.at(-1));
    const object=id=>game.locator('[data-object="'+id+'"]');
    const point=async (id,fraction=.5)=>{
        const target=object(id);
        await expect(target).toBeVisible();
        const box=await target.boundingBox();
        return {x:box.x+box.width*fraction,y:box.y+box.height/2};
    };
    const drag=async (from,to)=>{
        await page.mouse.move(from.x,from.y);
        await page.mouse.down();
        await page.mouse.move(to.x,to.y,{steps:4});
        await check('turn');
        await page.mouse.up();
    };
    const swipe=async (id,dx,dy,fraction)=>{
        const from=await point(id,fraction);
        await drag(from,{x:from.x+dx,y:from.y+dy});
    };
    const retry=async wrong=>{
        const before=await page.evaluate(()=>window.heard.length);
        const current=await cue(), done=game.locator('.ll-say-done'), count=await done.count();
        await wrong();
        await expect.poll(()=>page.evaluate(()=>window.heard.length)).toBeGreaterThan(before);
        await check('turn');
        expect(await cue()).toBe(current);
        await expect(done).toHaveCount(count);
    };
    const choose=async (id,verb,index)=>{
        if(id==='apple'&&verb!=='eat') {
            const slot=verb==='on'?'on2':verb;
            if(index%2)return object(slot).tap();
            return drag(await point('apple'),await point(slot));
        }
        if(verb==='pull')return swipe(id,0,64);
        if(verb==='sit') {
            await retry(()=>swipe(id,0,-68));
            return swipe(id,0,64);
        }
        if(verb==='stand')return swipe(id,0,-68);
        if(verb==='write') {
            await retry(async()=>drag(await point('pen'),await point('teacher')));
            return drag(await point('pen'),await point('paper'));
        }
        if(verb==='wipe')return swipe(id,58,0);
        if(verb==='give'||verb==='toss')return drag(await point(id),await point('teacher'));
        if(id==='door'&&verb==='open')return object('handle').click();
        if(id==='door'&&verb==='shut')return swipe(id,100,0);
        if(id==='cupboard'&&verb==='open')return swipe(id,-90,0,.25);
        if(id==='light'&&verb==='on')return swipe(id,0,72);
        if(verb==='up'&&index===0)return swipe(id,0,-92);
        if(verb==='down'&&id==='cow')return swipe(id,0,120);
        return object(id).tap();
    };
    // The first cue is queued without pressing anything. Direct links may
    // still need the browser's first audio unlock gesture.
    await check('turn');
    await expect(play).toBeHidden();
    const roomFirst=await cue();
    expect(roomFirst).toMatch(/^(light-on|cupboard-open|door-knock|chair-pull|(clock|flower|piano)-find)$/);
    await game.locator('.ll-say-voice').click();
    expect(await cue()).toBe(roomFirst);
    expect(await game.locator('.ll-say-target').count()).toBeGreaterThanOrEqual(8);
    const used=new Set(), chairSequence=[];
    const tab=chapter=>game.locator('[data-chapter="'+chapter+'"]');
    for(const [chapter,size] of [['room',14],['desk',7],['toys',10],['places',7]]) {
        await check('turn');
        await expect(tab(chapter)).toHaveAttribute('aria-pressed','true');
        if(chapter==='desk')await page.setViewportSize({width:1024,height:650});
        if(chapter==='toys') {
            await page.setViewportSize({width:390,height:844});
            await expect.poll(async ()=>(await point('ball')).x).toBeLessThan(390);
            const first=await cue();
            const toy=first.split('-')[0];
            expect(first).toMatch(/-up$/);
            await game.locator('.ll-say-voice').click();
            expect(await cue()).toBe(first);

            // A cancelled touch must not pick up the toy or leave a stale drag
            // that turns the next, deliberately wrong, swipe into a synthetic tap.
            const touch=await page.context().newCDPSession(page);
            const start=await point(toy);
            await touch.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[start]});
            await touch.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{...start,y:start.y-76}]});
            await touch.send('Input.dispatchTouchEvent',{type:'touchCancel',touchPoints:[]});
            await touch.detach();
            await check('turn');
            await retry(()=>swipe(toy,0,87));
            await expect(game.locator('[data-verb]')).toHaveCount(0);
        }
        for(let i=0;i<size;i++) {
            await check('turn');
            await expect(game.locator('.ll-say-done')).toHaveCount(i);
            const name=await cue();
            used.add(name);
            if(name.startsWith('chair-')||name==='piano-play')chairSequence.push(name);
            await test.step(name,async()=>{
                await choose(...name.split('-'),i);
                if(i<size-1)await expect(game.locator('.ll-say-done')).toHaveCount(i+1);
                await expect(game.locator('[data-verb]')).toHaveCount(0);
            });
        }
    }
    expect(chairSequence).toEqual(['chair-pull','chair-sit','chair-stand','piano-play']);
    expect(used.size).toBe(37);
    await check('won');await play.click();await check('turn');
    // Repeat only as far as the alternative gestures. Follow the shuffled
    // recordings so these runs exercise the same state changes as normal play.
    const replayThrough=async (chapter,last,alternatives)=>{
        if(chapter==='desk') {
            await tab('toys').click();await check('turn');
            await tab('desk').click();await check('turn');
            await expect(object('water')).toBeVisible();
        }
        const size=await game.locator('.ll-say-meter i').count();
        for(let i=0;i<size;i++) {
            const name=await cue();
            if(alternatives[name])await alternatives[name]();
            else await choose(...name.split('-'),i);
            await check('turn');
            await expect(game.locator('.ll-say-done')).toHaveCount(i+1);
            if(name===last)return;
        }
        throw Error('Missing recording '+last);
    };
    await replayThrough('room','chair-stand',{
        'chair-pull':()=>object('chair').tap(),
        'chair-sit':()=>object('chair').tap(),
        'chair-stand':()=>object('boy').tap(),
    });
    // Check the rendered DOM after rounding projected hit areas to CSS
    // pixels. The chair must not steal taps on the cupboard after standing.
    await page.setViewportSize({width:960,height:600});
    await expect.poll(async ()=>(await point('cupboard')).x).toBeGreaterThan(480);
    await object('cupboard').click({trial:true});
    await object('chair').click({trial:true});
    await replayThrough('desk','pen-toss',{
        'paper-write':()=>object('pen').click(),
        'pen-toss':()=>object('pen').tap(),
    });
    await replayThrough('desk','paper-write',{'paper-write':()=>object('paper').tap()});
    await replayThrough('desk','paper-write',{'paper-write':()=>swipe('paper',58,0)});
    await game.locator('.ll-say-exit').click();
    await expect(game).toHaveCount(0);
    expect(errors).toEqual([]);
});
