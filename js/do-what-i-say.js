/* global AudioContext */
(() => {
    'use strict';

    const toys = ['bird','lion','cow','ball'];
    const chapters=['room','desk','toys','places'];
    const furniture=['door','light','cupboard','chair','piano','clock','flower'];
    const supplies=['cloth','paper','pen','water','apple','hands'];
    const places=['on','under','front','behind','between','beside','inside'];
    const spots=[...places,'on2','under2','front2','behind2'];
    const positionOf=spot=>spot.replace(/2$/,'');
    const iconPaths = {
        close:'<path d="M8 8l16 16M24 8L8 24"/>',
        play:'<path fill="currentColor" d="M10 6l16 10L10 26z"/>',
        replay:'<path d="M4 12h5l7-6v20l-7-6H4z" fill="currentColor"/><path d="M21 11q5 5 0 10M25 6q10 10 0 20"/>',
        again:'<path d="M6 14a10 10 0 1 1 2 9M6 6v8h8"/>',
        toys:'<path d="M5 11L16 5l11 6v12l-11 5-11-5zM5 11l11 6 11-6M16 17v11M11 8l11 6"/>',
        room:'<path d="M3 15L16 4l13 11M7 13v14h7v-9h5v9h6V13"/>',
        desk:'<path d="M4 8h14v20H4zM8 14h6M8 19h4M23 21l-2 4 4-2 5-16-3-1z"/>',
        places:'<path d="M16 12c-12-7-16 9-6 15 2 1 4-1 6-1s4 2 6 1c10-6 6-22-6-15Zm0 0-2-8m3 4c0-4 4-6 8-5-1 4-3 6-8 5Z"/>',
        star:'<path stroke-width="1.5" fill="currentColor" d="M16 3l4.2 8.4 9.1 1.3-6.6 6.4 1.6 9.1L16 24l-8.3 4.2 1.6-9.1-6.6-6.4 9.1-1.3z"/>',
        hint:'<path fill="#fff7de" stroke="#854420" stroke-width="1.6" d="M12 27 4 17q-1-4 3-3l5 4V4q2-4 5 0v9q2-4 5 0 3-2 4 2 4-1 3 4l-3 9z"/>'
    };
    function icon(id) {
        return '<svg aria-hidden="true" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">'+iconPaths[id]+'</svg>';
    }
    function shuffle(list) {
        const out=list.slice();
        for(let i=out.length-1;i>0;i--) {
            const j=Math.floor(Math.random()*(i+1));
            [out[i],out[j]]=[out[j],out[i]];
        }
        return out;
    }
    // Shuffle independent groups while respecting the physical prerequisites.
    function sequence(chapter) {
        if(chapter==='room') {
            const intro=shuffle(['clock-find','flower-find','piano-find','light-on','door-knock','cupboard-open']);
            const rest=shuffle(['light-off','cupboard-shut','door-open','piano-play']);
            // Keep one continuous physical sequence at the table. The piano
            // is across the room, so Emir stands before going to play it.
            intro.splice(Math.floor(Math.random()*(intro.length+1)),0,'chair-pull','chair-sit','chair-stand');
            return [...intro,...rest,'door-shut'];
        }
        if(chapter==='desk') {
            const actions=shuffle(['cloth-wipe','apple-eat','hands-wash','paper-write','water-drink']);
            const written=actions.indexOf('paper-write');
            actions.splice(Math.min(5,Math.max(3,written+2)),0,'pen-toss');
            return [...actions,'water-give'];
        }
        if(chapter==='places')return shuffle(places).map(place=>'apple-'+place);
        // The outer pair and the inner pair occupy opposite sides in
        // both layouts. Keep a hand free on the same side as its next toy.
        const [a,b]=shuffle(['bird','ball']);
        const [c,d]=shuffle(['cow','lion']);
        const [x,y]=shuffle([a,b]);
        const [u,w]=shuffle([c,d]);
        return [a+'-up',b+'-up',x+'-down',y+'-down',c+'-up',d+'-up',
            u+'-down',w+'-down','cow-up','cow-give'];
    }

    // Decoded once per visit. Sample the recording itself for lip motion,
    // leaving pauses and the response animations silent on the teacher's face.
    function soundBank(base,version,signal) {
        const ctx=new AudioContext();
        const sounds=new Map();
        let current;
        // Start the audio context during the game-card click. A direct URL may
        // leave it suspended until the first touch anywhere on the stage.
        ctx.resume().catch(()=>{});
        const pending=new Map();
        async function decode(name) {
            const response=await fetch(base+name+'.mp3'+version,{signal});
            if(!response.ok)throw Error('Audio '+response.status);
            const clip=await ctx.decodeAudioData(await response.arrayBuffer());
            const channel=clip.getChannelData(0);
            const step=Math.round(clip.sampleRate/30);
            const track=[];
            for(let i=0;i<channel.length;i+=step) {
                let sq=0;
                for(let j=i;j<Math.min(channel.length,i+step);j++)sq+=channel[j]**2;
                track.push(Math.min(1,Math.max(0,Math.sqrt(sq/step)*7-.032)));
            }
            sounds.set(name,{clip,track});
        }
        function preload(name) {
            if(!pending.has(name))pending.set(name,decode(name).catch(()=>false));
            return pending.get(name);
        }
        function stop() {
            current?.src.stop();
            current=null;
        }
        function play(name) {
            if(!sounds.has(name))return false;
            stop();
            const {clip,track}=sounds.get(name);
            const src=ctx.createBufferSource();
            src.buffer=clip;src.connect(ctx.destination);
            current={src,track,at:ctx.currentTime};
            src.onended=()=>{ if(current?.src===src)current=null; };
            src.start();
            return true;
        }
        function lips() {
            if(!current)return 0;
            const i=Math.floor((ctx.currentTime-current.at)*30);
            const a=current.track;
            return (a[i-1]||0)*.2+(a[i]||0)*.53+(a[i+1]||0)*.27;
        }
        function tone(freq,delay,volume,duration,end=freq) {
            const osc=ctx.createOscillator(), amp=ctx.createGain();
            const time=ctx.currentTime+delay;
            osc.frequency.setValueAtTime(freq,time);
            osc.frequency.exponentialRampToValueAtTime(end,time+duration);
            amp.gain.setValueAtTime(.0001,time);
            amp.gain.exponentialRampToValueAtTime(volume,time+.007);
            amp.gain.exponentialRampToValueAtTime(.0001,time+duration);
            osc.connect(amp).connect(ctx.destination);osc.start(time);osc.stop(time+duration);
        }
        function effect(verb,duration) {
            if(verb==='play') {
                [262,330,392,523].forEach((f,i)=>{
                    const when=duration*(.33+.12*i);
                    tone(f,when,.16,.82);
                    tone(f*2,when,.052,.42);
                    tone(f*3,when,.025,.18);
                });
            } else if(verb==='knock') {
                for(const t of [.4,.496,.593]) {
                    tone(196,duration*t,.22,.14,104);
                    tone(430,duration*t,.09,.078,210);
                }
            } else if(verb==='on'||verb==='off')tone(1200,duration*.46,.08,.07,244);
            else tone(198,duration*(verb==='up' ? 0.29:.7),.1,.145,72);
        }
        function reward(last) {
            (last?[523,659,784,1047]:[659,880]).forEach((f,i)=>tone(f,i*.104,.083,.45));
        }
        return {preload,ready:name=>sounds.has(name),play,stop,lips,effect,reward,audible:()=>ctx.state==='running',
            resume:()=>ctx.resume(),dispose(){ stop();ctx.close(); }};
    }

    let active=false;
    function open({text,assets,onClose}) {
        if(active)return;
        active=true;
        const base=assets.base+'media/do-what-i-say/';
        const version='?ver='+encodeURIComponent(assets.version);
        const abort=new AbortController();
        const {signal}=abort;
        const reduced=window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const dialog=document.createElement('dialog');
        dialog.className='ll-say';
        dialog.setAttribute('aria-label',text.title);
        const oldOverflow=document.documentElement.style.overflow;
        document.documentElement.style.overflow='hidden';
        document.body.append(dialog);
        function el(tag,cls,parent=dialog) {
            const o=document.createElement(tag);
            o.className='ll-say-'+cls;parent.append(o);return o;
        }
        function button(parent,cls,label,glyph,handler) {
            const b=el('button',cls,parent);
            b.type='button';b.setAttribute('aria-label',label);
            if(glyph)b.innerHTML=icon(glyph);
            b.addEventListener('click',handler);
            return b;
        }
        const canvas=el('canvas','world');
        const field=el('div','field');
        const bar=el('div','bar');
        const selector=el('div','chapters',bar);
        const meter=el('div','meter',bar);
        const voice=button(dialog,'voice',text.replayAudio,'replay',repeat);
        const quit=button(dialog,'exit',text.close,'close',close);
        const call=el('div','call');
        const spinner=document.createElement('span');
        spinner.className='ll-game-loading-indicator';
        spinner.setAttribute('aria-hidden','true');
        call.append(spinner);
        const status=el('div','status',call);
        status.setAttribute('role','status');
        const start=button(call,'start',text.play,'play',begin);
        const tabs=chapters.map(k=>{
            const tab=button(selector,'tab',text[k],k,()=>{
                if(mode==='turn' && k!==chapter)reset(k);
            });
            tab.dataset.chapter=k;
            return tab;
        });
        const reward=el('div','reward');
        reward.innerHTML=icon('star');
        let scene,audio,frame,mode='loading',chapter='',queue=[],index=0,state={},action=null;
        let room=false,desk=false,placing=false;
        let hits={},targets={},lastPaint=0,lastTry=0,errors=0,hinted=false,drag=null,returning=null;
        const observer=new ResizeObserver(()=>{ resetPointer();scene?.resize();layoutNeeded=true;lastPaint=0; });
        observer.observe(canvas);
        dialog.addEventListener('cancel',ev=>{
            ev.preventDefault();
            if(drag)resetPointer(true);else close();
        });
        window.addEventListener('blur',()=>resetPointer(true),{signal});
        dialog.showModal();
        function close() {
            if(signal.aborted)return;
            abort.abort();
            cancelAnimationFrame(frame);
            observer.disconnect();
            audio?.dispose();scene?.dispose();
            dialog.close();dialog.remove();
            document.documentElement.style.overflow=oldOverflow;
            active=false;
            onClose?.();
        }
        function display(next) {
            mode=next;
            dialog.dataset.mode=mode;
            const live=next==='turn'||next==='move';
            field.hidden=next!=='turn';
            voice.hidden=bar.hidden=!live;
            voice.disabled=next==='move';
            call.hidden=live;
            tabs.forEach(tab=>tab.disabled=next==='move');
            const loading=next==='loading';
            start.hidden=loading;
            spinner.hidden=!loading;
            status.classList.toggle('ll-game-loading-label',loading);
            if(loading)status.textContent=text.loading;
        }
        function offer(label,glyph,caption) {
            status.textContent=caption;
            start.innerHTML=icon(glyph);
            start.setAttribute('aria-label',label);
            start.focus({preventScroll:true});
        }
        function fail() {
            if(signal.aborted)return;
            display('error');
            offer(text.retry,'again',text.error);
        }
        function reset(name) {
            resetPointer();
            returning=null;
            audio.stop();
            chapter=name;
            room=name==='room';desk=name==='desk';placing=name==='places';
            state={};action=null;index=0;
            queue=sequence(chapter);
            tabs.forEach(tab=>tab.setAttribute('aria-pressed',String(tab.dataset.chapter===chapter)));
            lastPaint=0;
            turn();
        }
        function begin() {
            if(mode==='error') {
                close();open({text,assets,onClose});return;
            }
            if(mode==='won')reset(chapters[0]);
        }
        function unlock() {
            if(!audio||audio.audible())return;
            audio.resume().catch(()=>{});
        }
        for(const event of ['pointerdown','touchend','keydown']) {
            dialog.addEventListener(event,unlock,{capture:true,signal});
        }
        function repeat() {
            if(mode!=='turn')return;
            lastTry=performance.now();
            unlock();
            audio.play(queue[index]);
        }
        // Freeze screen-space targets at the start of the turn. The moving
        // hand and toy can then follow the pointer without chasing hit boxes.
        let layoutNeeded=true;
        function layout() {
            for(const [id,b] of Object.entries(targets)) {
                const h=hits[id];
                b.style.left=Math.round(h.x)+'px';
                b.style.top=Math.round(h.y)+'px';
                b.style.width=Math.round(h.w)+'px';
                b.style.height=Math.round(h.h)+'px';
            }
        }
        function clearHint() {
            for (const t of field.querySelectorAll('.guided,.receiver'))t.classList.remove('guided','receiver');
        }
        function hint() {
            const [id,verb]=queue[index].split('-');
            const from=verb==='write'?'pen':verb==='stand'?'boy':
                verb==='open'&&id==='door'?'handle':id;
            const node=targets[from];
            if(node.classList.contains('guided'))return;
            let dx=0,dy=0;
            const {x,y,h}=hits[from];
            if(placing || verb==='give' || verb==='toss' || verb==='write') {
                const to=placing?verb:verb==='write'?'paper':'teacher';
                dx=hits[to].x-x;dy=hits[to].y-y;
                targets[to].classList.add('receiver');
            } else if(verb==='down') {
                dx=hits[id+'Pad'].x-x;dy=hits[id+'Pad'].y-y;
            } else if(verb==='up')dy=-Math.min(h,canvas.clientHeight*.21);
            else if(verb==='wipe')dx=Math.min(h*.56,60);
            else if(verb==='pull')dx=Math.min(74,h*.52);
            else if(verb==='sit'||verb==='stand')dy=(verb==='stand'?-1:1)*55;
            else if(id==='light')dy=Math.min(h*.36,56);
            else if(id==='cupboard')dx=(verb==='open'?-1:1)*Math.min(h*.42,68);
            else if(verb==='shut')dx=Math.min(h*.2,68);
            node.style.setProperty('--say-x',dx+'px');
            node.style.setProperty('--say-y',dy+'px');
            node.classList.add('guided');
        }
        function sideFor(id) {
            if(chapter!=='toys')return 0;
            if(state[id])return state[id];
            const preferred=hits[id].x<canvas.clientWidth/2?-1:1;
            return Object.values(state).includes(preferred)?-preferred:preferred;
        }
        function tapped(id) {
            if(placing)return ['apple',positionOf(id)];
            if(desk) {
                // A tap uses what is already on the desk. An explicit drop
                // takes precedence, including when it is the wrong action.
                if(id==='teacher')return state.paper&&!state.pen?['pen','toss']:['water','give'];
                if(id==='pen'&&!state.paper)return ['paper','write'];
                if(id==='water'&&state.water==='drink')return ['water','give'];
                return [id,({cloth:'wipe',paper:'write',pen:'toss',water:'drink',apple:'eat',hands:'wash'})[id]];
            }
            if(id==='chair'||id==='boy')return ['chair',!state.chair?'pull':state.chair==='sit'?'stand':'sit'];
            if(id==='piano')return [id,state.piano?'play':'find'];
            if(id==='flower'||id==='clock')return [id,'find'];
            if(id==='handle')return ['door','open'];
            if(id==='teacher')return ['cow','give'];
            if(id.endsWith('Pad'))return [id.slice(0,-3),'down'];
            if(id==='door')return [id,state.door?'shut':state.knocked?'open':'knock'];
            if(id==='light')return [id,state.light?'off':'on'];
            if(id==='cupboard')return [id,state.cupboard?'shut':'open'];
            return [id,state[id]?'down':'up'];
        }
        function inside(id,x,y,pad=0) {
            const r=hits[id];
            return r && Math.abs(x-r.x)<=r.w*.5+pad && Math.abs(y-r.y)<=r.h*.5+pad;
        }
        function nearestSpot(x,y) {
            return spots.filter(key=>inside(key,x,y,12)).sort((a,b)=>
                Math.hypot(x-hits[a].x,y-hits[a].y)-Math.hypot(x-hits[b].x,y-hits[b].y))[0];
        }
        function gesture(d) {
            if(placing && d.origin==='apple') {
                d.spot=nearestSpot(d.x+d.dx,d.y+d.dy);
                return d.spot?tapped(d.spot):null;
            }
            if(d.travel<13||d.origin.endsWith('Pad')||d.origin==='teacher')return tapped(d.origin);
            const {id,dx,dy}=d;
            if(desk) {
                if(id==='pen') {
                    if(d.over==='teacher')return ['pen','toss'];
                    if(d.over==='paper')return ['paper','write'];
                    if(d.over)return [d.over,'drop'];
                }
                if(id==='water'&&d.over==='teacher')return ['water','give'];
                return tapped(id);
            }
            if(id==='chair'&&state.chair&&Math.abs(dy)>25&&Math.abs(dy)>Math.abs(dx)*.66)
                return ['chair',dy<0?'stand':'sit'];
            if(id==='door') {
                if(Math.abs(dx)>Math.abs(dy)*.55)return [id,dx<0?'open':'shut'];
                return [id,dy>0?'open':'shut'];
            }
            if(id==='cupboard') {
                const out=(d.x<hits.cupboard.x?-1:1)*dx;
                if(Math.abs(d.x-hits.cupboard.x)<hits.cupboard.w*.11 || Math.abs(dy)>Math.abs(dx))
                    return tapped(id);
                return [id,out>0?'open':'shut'];
            }
            if(room)return tapped(id);
            if(state[id] && inside('teacher',d.x+dx,d.y+dy,24))
                return [id,'give'];
            if(Math.abs(dy)>13)return [id,dy<0?'up':'down'];
            return tapped(id);
        }
        function resetPointer(cancelled=false) {
            if(!drag)return;
            if(cancelled && drag.started && !reduced) {
                returning={...drag,backAt:performance.now()};
            }
            const node=targets[drag.origin];
            if(node.hasPointerCapture(drag.pointer))node.releasePointerCapture(drag.pointer);
            node.classList.remove('grabbing');
            clearHint();
            drag=null;
            lastTry=performance.now();
        }
        function startPointer(e,id) {
            if(mode!=='turn'||drag||!e.isPrimary||e.button!==0||!audio.audible())return;
            returning=null;
            const object=id==='handle'?'door':id==='boy'?'chair':id;
            clearHint();
            drag={origin:id,id:object,side:sideFor(object),pointer:e.pointerId,
                x:e.clientX,y:e.clientY,dx:0,dy:0,travel:0,extend:0,distance:0};
            e.currentTarget.setPointerCapture(e.pointerId);
        }
        function track(e) {
            if(!drag||e.pointerId!==drag.pointer)return;
            const d=drag;
            d.dx=e.clientX-d.x;d.dy=e.clientY-d.y;
            d.travel=Math.hypot(d.dx,d.dy);
            if(d.travel>=10 && !d.started) {
                d.started=performance.now();
                targets[d.origin].classList.add('grabbing');
            }
            d.distance=Math.min(1,d.travel/Math.max(62,hits[d.id].h*.58));
            if(placing&&d.origin==='apple') {
                const near=nearestSpot(e.clientX,e.clientY);
                for(const key of spots)targets[key].classList.toggle('receiver',key===near);
            }
            if(desk&&d.started&&(d.id==='pen'||d.id==='water')) {
                const x=e.clientX,y=e.clientY;
                const from=hits.pen,to=hits.paper;
                const onPage=d.id==='pen'&&inside('paper',x,y,18);
                d.over=onPage?'paper':inside('teacher',x,y,24)?'teacher':
                    ['hands','cloth','apple','water'].find(key=>key!==d.id&&inside(key,x,y));
                if(d.id==='pen') {
                    const span=Math.hypot(from.x-to.x,from.y-to.y);
                    d.paper=Math.max(0,1-Math.hypot(x-to.x,y-to.y)/span);
                    targets.paper.classList.toggle('receiver',onPage);
                }
                targets.teacher.classList.toggle('receiver',d.over==='teacher');
            } else if(d.id==='cow'&&state.cow) {
                targets.teacher.classList.toggle('receiver',inside('teacher',e.clientX,e.clientY,24));
            }
        }
        function endPointer(e) {
            if(!drag||e.pointerId!==drag.pointer)return;
            track(e);
            const d=drag;
            const attempt=gesture(d);
            resetPointer(!attempt);
            if(!attempt)return;
            const [id,verb]=attempt;
            answer(id,verb,d.started&&(d.id===id||d.id==='pen')&&d.travel>=13?d:null,d.spot||d.origin);
        }
        function turn() {
            errors=0;hinted=false;
            const cue=queue[index];
            if(!audio.ready(cue)) {
                display('loading');
                audio.preload(cue).then(ok=>{
                    if(!signal.aborted && mode==='loading')ok===false?fail():turn();
                });
                return;
            }
            display('turn');
            if(index===0) {
                queue.forEach(audio.preload);
                const next=chapters[chapters.indexOf(chapter)+1];
                if(next)sequence(next).forEach(audio.preload);
            }
            meter.replaceChildren();
            meter.setAttribute('aria-label',text.progress+' '+index+' / '+queue.length);
            for(let i=0;i<queue.length;i++)el('i',i<index?'done':i===index?'now':'dot',meter);
            field.replaceChildren();targets={};
            const ids=room?[...furniture,...(state.door?[]:['handle']),
                ...(['pull','sit'].includes(state.chair)?['boy']:[])]:
                desk?['teacher',...supplies.filter(id=>state[id]!=='toss')]:
                placing?[...spots,'apple']:[
                ...(state.cow?['teacher']:[]),
                ...toys.filter(id=>state[id]).map(id=>id+'Pad'), ...toys
            ];
            for(const id of ids) {
                const [object,verb]=tapped(id);
                const label=placing?(id==='apple'?text.apple:text[verb==='on'?'seat':verb]):
                    verb==='play'?text.playPiano:text[verb]+' · '+text[id==='pen'?'pen':id==='boy'?'boy':object];
                const b=targets[id]=button(field,'target',label,null,e=>{
                    // Keyboard and assistive activation. Pointer actions commit
                    // on release and must not also trigger a synthetic click.
                    if(e.detail===0 && (!placing||id!=='apple') && audio.audible())answer(object,verb,null,id);
                });
                b.dataset.object=id;
                b.innerHTML='<span>'+icon('hint')+'</span>';
                b.onpointerdown=e=>startPointer(e,id);
                b.onpointermove=track;
                b.onpointerup=endPointer;
                b.onpointercancel=b.onlostpointercapture=e=>{
                    if(e.pointerId===drag?.pointer)resetPointer(true);
                };
            }
            layoutNeeded=true;
            draw(performance.now());
            repeat();
        }
        function answer(id,verb,gesture=null,origin=id) {
            if(mode!=='turn')return;
            clearHint();resetPointer();
            if(queue[index]!==id+'-'+verb) {
                const node=targets[origin]||targets[id];
                if(gesture&&!reduced)returning={...gesture,backAt:performance.now()};
                errors++;
                if(!reduced)node.animate([{translate:'0'},{translate:'-7px'},{translate:'7px'},{translate:'0'}],260);
                node.classList.add('retry');
                setTimeout(()=>node.classList.remove('retry'),430);
                repeat();
                return;
            }
            returning=null;
            display('move');
            const duration=reduced?720:verb==='play'?2780:verb==='find'?1490:room||desk?2180:
                placing?1320:verb==='give'?2180:gesture?1020:1430;
            action={id,verb,side:sideFor(id),at:performance.now(),duration,t:0,drag:gesture,spot:origin};
            audio.stop();audio.effect(verb,duration/1000);
        }
        function finish() {
            const {id,verb,side,spot}=action;
            action=null;
            if(placing)state.apple=spot;
            else if(desk||id==='chair')state[id]=verb;
            else if(verb==='knock')state.knocked=true;
            else if(room)state[id]=verb==='open'||verb==='on'||verb==='find';
            else if(verb==='up')state[id]=side;
            else if(verb==='down')delete state[id];
            else state[id]='given';
            index++;
            if(index<queue.length){turn();return;}
            const next=chapters[chapters.indexOf(chapter)+1];
            if(next){reset(next);return;}
            display('won');
            offer(text.again,'again',text.win);
        }
        function draw(now) {
            const mouth=audio.lips();
            let tracking=drag?.started?drag:null;
            if(tracking)tracking.extend=Math.min(1,Math.max(0,(now-drag.started)/145));
            else if(returning) {
                const t=Math.min(1,Math.max(0,(now-returning.backAt)/275));
                const weight=1-t*t*(3-2*t);
                if(t===1)returning=null;
                else tracking={...returning,dx:returning.dx*weight,dy:returning.dy*weight,
                    distance:returning.distance*weight,extend:returning.extend*weight};
            }
            const next=scene.render({time:now/1000,room,desk,places:placing,voice:mouth,state,action,reduced,drag:tracking});
            if(!tracking)hits=next;
            voice.classList.toggle('talking',mouth>.1);
            if(voice.classList.contains('muted')===audio.audible()) {
                voice.classList.toggle('muted',!audio.audible());
                voice.setAttribute('aria-label',audio.audible()?text.replayAudio:text.listen);
            }
            if(mode==='turn'&&layoutNeeded){layout();layoutNeeded=false;}
        }
        function tick(now) {
            if(signal.aborted)return;
            frame=requestAnimationFrame(tick);
            if(mode==='error'||document.hidden)return;
            if(mode==='move') {
                action.t=Math.max(0,Math.min(1,(now-action.at)/action.duration));
                if(action.t>(action.verb==='give' ? .885 : .75)&&!action.rewarded) {
                    action.rewarded=true;
                    audio.reward(index===queue.length-1);
                    meter.children[index].className='ll-say-done';
                    if(!reduced)reward.animate([{opacity:0,transform:'scale(.35)'},{opacity:1,offset:.34,transform:'scale(1.25)'},{opacity:0,transform:'translateY(-60%)'}],570);
                }
                if(action.t===1)finish();
            } else if(mode==='turn'&&!audio.audible()) {
                lastTry=now;
            } else if(mode==='turn'&&!drag) {
                const elapsed=now-lastTry;
                if(elapsed>4900&&!hinted) {hinted=true;repeat();}
                if(elapsed>(errors?1700:hinted?2300:index===0?3200:Infinity))hint();
            }
            // Cap background animation while the player considers a move.
            const delay=mode==='move'||drag?.started||returning?16:audio.lips()>0?32:81;
            if(now-lastPaint<delay)return;
            lastPaint=now;
            draw(now);
        }
        display('loading');
        async function load() {
            audio=soundBank(base,version,signal);
            const stage=import(assets.base+'js/do-what-i-say-scene.js'+version)
                .then(mod=>mod.createScene(canvas,base+'ev.bin'+version)).then(value=>{
                    if(signal.aborted)value.dispose();else scene=value;
                });
            sequence(chapters[0]).forEach(audio.preload);
            await stage;
            if(signal.aborted)return;
            reset(chapters[0]);
            tick(performance.now());
        }
        load().catch(fail);
    }
    window.LLDoWhatISay={open};
})();
