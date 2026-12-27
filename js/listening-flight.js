// Kelime Uçuşu · a single-cue listening game for LL Tools.
// All scenery, characters and geometry are procedural. No remote resources.
window.LLListeningGames = window.LLListeningGames || {};
window.LLListeningGames.flight = function flight(g) {
  'use strict';
  const {root, signal} = g;
  const format = (template, ...args) => template.replace(/%(\d+)\$[ds]/g, (_, n) => String(args[n - 1]));
  const PI=Math.PI, TAU=PI*2, {sin,cos,min,max,abs,floor}=Math;
  const clamp=(n,a=0,b=1)=>min(b,max(a,n)), mix=(a,b,t)=>a+(b-a)*t;
  const ease=t=>(t=clamp(t))*t*(3-2*t);
  const routes=[
    {name:g.text.flightValley, sky:['#43b3e6','#a1e4f5','#fff0c6'],fog:'#ffefd6',sun:'#fff8cb',key:'#fff1d5',ground:[0xa8cf63,0x84bb57,0x80be75],water:0x35c3cd,pine:0x167863,bush:0xe5943b,bank:0xffdc87,rock:0x7c95a8,peak:0x62899b,base:0x407e88},
    {name:g.text.flightCanyon, sky:['#698ecf','#ffbc9c','#fff4bf'],fog:'#ffd7b2',sun:'#fff8cc',key:'#ffc18b',ground:[0xf4b166,0xe98553,0xd67553],water:0x188a9e,pine:0x43735a,bush:0xe05236,bank:0xffdfa2,rock:0xbc5d45,peak:0xad5554,base:0x8d4a45},
    {name:g.text.flightPass, sky:['#293476','#aa8fd7','#ffb7a0'],fog:'#e4c8eb',sun:'#fff3c5',key:'#ffd3b8',ground:[0xf6f8ff,0xd6ecff,0xf9f2f9],water:0x4298ba,pine:0x1f5662,bush:0x487582,bank:0xace6ea,rock:0x7876a0,peak:0x6a678b,base:0x515478}
  ];
  // Scenery has its own seed. Resizing, frame rate, WebGL availability and FX cannot
  // change which word comes next or which gate is the right one in a seeded run.
  const seed=1+floor(g.rng()*2147483645);
  function random(seed){return ()=>((seed=seed*16807%2147483647)-1)/2147483646;}
  const perLeg=[0,3,4,6][g.level],total=perLeg*3;
  // Photos sit on the same hit targets in both renderers. Keep their rings
  // neutral so the clue is the picture alone, without a second color cue.
  const pictures=!g.cards.some(c=>c.color);
  const pool=g.cards.filter(c=>c.audio&&(pictures?c.image:c.color));
  if(pool.length<3) throw new Error(g.text.flightMissing);
  const ringColor=c=>pictures?'#ffc245':c.color;
  const instruction = pictures ? g.text.flightChoosePicture : g.text.flightChooseColor;
  function photo(card){
    const img=new Image();img.alt='';img.draggable=false;img.className='fl-photo';img.src=card.image;
    return img;
  }
  const star='<svg viewBox="0 0 32 32" aria-hidden="true"><path fill="currentColor" stroke="var(--outline,#fdf6cf)" stroke-width="2" stroke-linejoin="round" d="M16 1.85L20.4 10.8L30.25 12.25L23.12 19.18L24.8 29L16 24.36L7.2 29L8.88 19.18L1.75 12.25L11.6 10.8Z"/></svg>';
  const book='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6Q7 3 2 5v14q5-2 10 1 5-3 10-1V5q-5-2-10 1v14" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-width="2"/></svg>';
  const check='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12l5 5L20 6" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-linecap="round" stroke-width="3"/></svg>';
  const glint='<i class="fl-glint" aria-hidden="true"><svg viewBox="0 0 40 40"><path fill="#ffcf43" d="m20 0 4 15 16 5-16 4-4 16-4-16-16-4 16-5Z"/><path fill="white" d="m20 4 2 14 14 2-14 2-2 14-2-14-14-2 14-2Z"/></svg></i>';
  const ear='<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 9v6h4l5 4V5L7 9z" fill="currentColor"/><path d="M15 8Q19 12 15 16M18 4Q26 12 18 20" stroke="currentColor" stroke-linecap="round" stroke-width="2"/></svg>';
  const tap='<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13a8 8 0 1 1 14 0"/><path fill="#17314c" d="M10 19V9a2.5 2.5 0 1 1 5 0v6c1-3.5 5-2.4 5 .4 2-2 4.8-.8 4.7 1.8 1-1.5 4-1.4 4 1.2v2.3a10 10 0 0 1-3 7.6l-1.5 1.5h-12L4.4 20c-2.1-3 1.1-5.4 3.2-3.3Z"/></svg>';
  const arrow='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h17m-6-6 6 6-6 6"/></svg>';
  const flag='<svg viewBox="0 0 108 92" aria-hidden="true"><g transform="rotate(9,53,45)" stroke="#112941" stroke-linejoin="round"><path stroke-width="9" stroke-linecap="round" d="M19 11v73"/><path stroke="#ffdc60" stroke-width="4" stroke-linecap="round" d="M19 11v73"/><path fill="#fff" stroke-width="4" d="M19 9C47 0 57 22 95 9V59C58 72 45 49 19 59Z"/><path fill="#15304c" stroke="none" d="M19 9Q27 6 38 8V25Q27 23 19 26ZM38 25Q48 26 57 29V45Q48 43 38 42ZM57 12Q66 14 76 13V30Q66 31 57 29ZM76 30Q86 29 95 26V42Q86 46 76 46ZM19 42Q28 40 38 42V58Q28 56 19 59ZM57 45L76 46V63Q66 63 57 61Z"/></g></svg>';
  const peaks='<svg viewBox="0 0 32 26" aria-hidden="true"><path fill="#a9deef" d="M0 24 14 2l14 22Z"/><path fill="#fff" d="m6 15 8-13 8 13-5-2-3 3-3-3Z"/><path fill="#47bd99" d="M14 24 24 9l8 15Z"/></svg>';
  root.innerHTML=`<style>
    .ll-listening-flight{direction:ltr;position:absolute;inset:0;isolation:isolate;overflow:hidden;user-select:none;-webkit-user-select:none;touch-action:none;color:white;font-size:16px;background:#a0e4ee;container-type:size;line-height:1.2;font-weight:750}
    .ll-listening-flight *{box-sizing:border-box}
    .ll-listening-flight button{all:unset;box-sizing:border-box;font:inherit;text-align:center;touch-action:none;cursor:pointer}
    .ll-listening-flight .fl-labels:focus-visible{outline:3px solid white;outline-offset:2px}
    .ll-listening-flight svg{flex:none;vertical-align:middle}
    .ll-listening-flight canvas,.ll-listening-flight .fl-sky,.ll-listening-flight .fl-veil{display:block;position:absolute;inset:0;width:100%;height:100%;pointer-events:none}
    .ll-listening-flight .fl-veil{background:radial-gradient(ellipse,#fffcee 5%,#fff9e7 48%,#ffeeca);opacity:0;z-index:5}
    .ll-listening-flight .fl-top,.ll-listening-flight .fl-message,.ll-listening-flight .fl-labels{position:absolute;display:flex;align-items:center;justify-content:center;gap:.5em;background:rgba(13,41,64,.93);border:1px solid #ffffff7d;box-shadow:0 3px 9px #14365332;pointer-events:none;z-index:3}
    .ll-listening-flight .fl-top,.ll-listening-flight .fl-labels{left:clamp(8px,2.3vmin,24px);top:clamp(8px,2.3vmin,24px);border-radius:30px;padding:.58em .83em;font-size:clamp(13px,2.3vmin,17px)}
    .ll-listening-flight .fl-labels{left:auto;right:clamp(8px,2.3vmin,24px);pointer-events:auto;min-width:44px;min-height:42px;padding:.3em .68em;cursor:pointer;color:white;font-weight:800;font-size:17px}
    .ll-listening-flight .fl-labels[aria-pressed=true]{color:#112941;background:#ffe07f;border-color:#112941}
    .ll-listening-flight .fl-top>svg{width:1.45em;height:1.4em}
    .ll-listening-flight .fl-top strong{white-space:nowrap;letter-spacing:.04em;font-weight:850}
    .ll-listening-flight .fl-track{display:flex;gap:3px;align-items:center;padding-left:.55em;border-left:1px solid #ffffff58}
    .ll-listening-flight .fl-track svg{width:1.37em;height:1.37em;color:#345069;--outline:#adc3d4}
    .ll-listening-flight .fl-track svg.done{color:#ffd349;--outline:#fff1a6}
    .ll-listening-flight .fl-track svg.pop{animation:fl-light .36s ease-out}
    .ll-listening-flight .fl-study{display:none;background:#105055;border-color:#acfff1}
    .ll-listening-flight.studying .fl-top{display:none}
    .ll-listening-flight.studying .fl-study{display:flex}
    .ll-listening-flight .fl-glint{position:absolute;top:0;left:0;display:none;z-index:4;pointer-events:none;filter:drop-shadow(0 0 7px #ffdf74)}
    .ll-listening-flight .fl-glint svg{display:block;width:100%;height:100%}
    .ll-listening-flight .fl-glint::after,.ll-listening-flight .fl-glint::before{content:"";position:absolute;width:12%;height:12%;border-radius:50%;background:white;left:66%;top:96%;box-shadow:0 0 4px gold}
    .ll-listening-flight .fl-glint::before{left:35%;top:136%;width:8%;height:8%}
    @keyframes fl-light{0%{transform:scale(1.7)}100%{transform:scale(1)}}
    .ll-listening-flight .fl-pickup{width:1em;height:1em;position:absolute;color:#ffce25;--outline:#fffcdd;filter:drop-shadow(0 2px 2px #75401299);pointer-events:none;z-index:4;display:none}
    .ll-listening-flight .fl-pickup svg{display:block;width:100%;height:100%}
    .ll-listening-flight .fl-finish{position:absolute;top:31%;left:50%;transform:translate(-50%,-50%);width:min(34vw,29cqh);z-index:3;filter:drop-shadow(0 4px 3px #11244344);pointer-events:none;display:none}
    .ll-listening-flight .fl-finish.show{display:block;animation:fl-finish .4s cubic-bezier(.2,.8,.2,1.5)}
    @keyframes fl-finish{from{transform:translate(-50%,-50%) scale(.46) rotate(-20deg)}}
    .ll-listening-flight .fl-message{bottom:clamp(11px,3.2cqh,44px);left:50%;transform:translateX(-50%);max-width:96%;padding:.57em .93em;border-radius:2em;font-size:clamp(16px,min(4.8cqw,3.7cqh),23px);font-weight:830;letter-spacing:-.01em}
    .ll-listening-flight .fl-message svg{height:1.37em;width:1.37em;flex:none;color:#ffe993}
    .ll-listening-flight .fl-message svg:nth-child(2){color:#bfd6e5;width:1.03em}
    .ll-listening-flight .fl-message.good{background:#0c5046;border-color:#b5f9de}
    .ll-listening-flight .fl-message.retry{background:#692e33;border-color:#ffdacd}
    .ll-listening-flight .fl-message i{width:1.2em;height:1.2em;border-radius:50%;border:2px solid #fff}
    .ll-listening-flight .fl-photo{pointer-events:none;object-fit:cover;border-radius:50%;background:#fff;box-shadow:0 0 0 1.5px #fff,0 0 0 3px #122b45}
    .ll-listening-flight .fl-message .fl-photo{width:1.72em;height:1.72em;flex:none}
    .ll-listening-flight .fl-gate .fl-photo{position:absolute;width:76%;height:76%;animation:fl-open .36s ease-out}
    .ll-listening-flight .fl-gate.active .fl-photo,.ll-listening-flight .fl-gate:focus-visible .fl-photo{transform:scale(1.055)}
    .ll-listening-flight .fl-gate.miss .fl-photo{filter:grayscale(1) brightness(.65)}
    @keyframes fl-open{from{transform:scale(.74)}}
    .ll-listening-flight .fl-gate{display:flex;align-items:center;justify-content:center;appearance:none;position:absolute;transform:translate(-50%,-50%);border:0;outline:none;background:transparent;color:white;border-radius:50%;padding:0;box-shadow:none;font:inherit;touch-action:none;-webkit-tap-highlight-color:transparent;cursor:pointer;z-index:2}
    .ll-listening-flight .fl-gate:disabled{opacity:1;cursor:default}
    .ll-listening-flight .fl-gate span{position:absolute;display:flex;align-items:center;gap:.34em;background:#112e47;color:white;padding:.3em .62em .3em .38em;border-radius:1.4em;border:1.5px solid #fff;white-space:normal;width:max-content;text-wrap:balance;font-size:clamp(12px,min(3.6cqw,3.4cqh),19px);line-height:1.12;font-weight:780;box-shadow:0 2px 7px #0003}
    .ll-listening-flight .fl-gate b{display:grid;place-items:center;font-size:.87em;min-height:1.36em;min-width:1.36em;border-radius:99px;background:#ffffff29;font-weight:800}
    .ll-listening-flight .fl-gate span.long{letter-spacing:-.03em;padding-inline:.32em;overflow-wrap:anywhere}
    .ll-listening-flight .fl-gate span.long b{display:none}
    .ll-listening-flight .fl-gate.active span,.ll-listening-flight .fl-gate:focus-visible span{background:#fff9dc;border-color:#112e47;color:#112e47;box-shadow:0 0 0 3px white}
    .ll-listening-flight .fl-gate.active b,.ll-listening-flight .fl-gate:focus-visible b{background:#ffce5c}
    .ll-listening-flight .fl-gate.miss span{background:#692e33}
    .ll-listening-flight .fl-gate:focus-visible{outline:3px dashed white;outline-offset:1px}
    .ll-listening-flight .fl-gate .fl-flag{z-index:1;font-style:normal;font-size:clamp(23px,min(9cqw,9cqh),58px);font-weight:900;color:white;text-shadow:0 2px 5px #0008}
    .ll-listening-flight .fl-gate .fl-flag:not(:empty){border-radius:50%;background:#692e33dd;line-height:1.12;width:1.12em;height:1.12em}
    .ll-listening-flight .fl-gate.confirmed .fl-flag{position:absolute;right:8%;bottom:10%;background:#0a685ce6;border:2px solid #d9fff7;font-size:clamp(18px,min(6cqw,7cqh),42px);box-sizing:content-box}
    .ll-listening-flight .fl-gates.passing .fl-gate{pointer-events:none;will-change:transform,opacity}
    .ll-listening-flight .fl-gates.passing :is(span,.fl-flag){display:none}
    .ll-listening-flight:not(.with-text) .fl-gate em{display:none}
    .ll-listening-flight .fl-gate em{font-style:normal}
    .ll-listening-flight:not(.with-text) .fl-gate span{padding:.17em;min-width:1.8em;min-height:1.8em}
    .ll-listening-flight:not(.with-text) .fl-gate b{display:grid;background:none}
    @media (pointer:coarse){.ll-listening-flight:not(.with-text) .fl-gate span{display:none}}
    .ll-listening-flight.calm *{animation:none!important}
    .ll-listening-flight.fl-paused *{animation-play-state:paused!important}
    @container (height < 370px){.ll-listening-flight .fl-message{font-size:14px;padding:.35em .8em;bottom:5px}.ll-listening-flight .fl-top{font-size:12px;padding:.3em .66em;top:6px}.ll-listening-flight .fl-gate span{padding-block:.18em}}
    @container (width < 400px){.ll-listening-flight .fl-gate span{font-size:12px;padding-inline:.34em}.ll-listening-flight .fl-message{font-size:16px;gap:.44em}}
    @container (width < 360px){.ll-listening-flight .fl-track{gap:1px}.ll-listening-flight .fl-track svg{width:1.2em;height:1.2em}.ll-listening-flight .fl-top{gap:.3em;padding-inline:.54em}}
  </style>
  <div class="fl-post ll-listening-flight">
    <canvas class="fl-sky" aria-hidden="true"></canvas><canvas class="fl-scene" aria-hidden="true"></canvas>
    <div class="fl-top" role="img">${peaks}<strong></strong><div class="fl-track">${star.repeat(perLeg)}</div></div>
    <div class="fl-top fl-study" role="img">${book}<div class="fl-track">${star.repeat(3)}</div></div>
    ${glint.repeat(2)}
    <button type="button" class="fl-labels" aria-pressed="false"></button>
    <div class="fl-gates" role="group"></div>
    <div class="fl-message" role="status" aria-live="polite"></div>
    <div class="fl-finish" aria-hidden="true">${flag}</div>
    <div class="fl-pickup" aria-hidden="true">${star}</div>
    <div class="fl-veil"></div>
  </div>`;
  const $=q=>root.querySelector(q), shell=$('.fl-post'), sky=$('.fl-sky'), slots=$('.fl-gates'), status=$('.fl-message');
  const labels=$('.fl-labels'),stars=[...$('.fl-top').querySelectorAll('.fl-track svg')],pickup=$('.fl-pickup');
  const badges=[...root.querySelectorAll('.fl-study .fl-track svg')],glints=[...root.querySelectorAll('.fl-glint')];
  labels.textContent = g.text.flightLetters;
  labels.setAttribute('aria-label', pictures ? g.text.flightShowWords : g.text.flightShowColors);
  slots.setAttribute('aria-label', instruction);
  let canvas=$('.fl-scene'), W=1,H=1,F=1,radius=1,gap=1,Y=0,planeY=0,wing=0;
  let scene, frame, disposed=false;
  let route=-1,job=-1,target=null,attempt=0,buffer=pool.slice(),review=[],perfect=true;
  let study=null,previous=null;
  let phase='boot',selected=-1,opts=[],disabled=new Set(),buttons=[],replayId=0,aim=-1,drag=null;
  let prev=0,flightAt=0,entered=0,clock=0,scroll=0,xPlane=0,lean=0,turnAt=-Infinity,veilAt=-1,veilOpacity=0;
  let voice=Promise.resolve(),landing=null;
  const completeAt=g.reduced?300:1010;
  const starPoints=Array.from({length:10},(_,k)=>{
    const a=PI/2+k*PI/5,r=(k%2?.495:1);
    return [r*cos(a),r*sin(a)];
  });
  shell.classList.toggle('calm',g.reduced);
  function showLabels(enabled){
    labels.setAttribute('aria-pressed',String(enabled));
    shell.classList.toggle('with-text',enabled);
  }
  showLabels(g.level===1);
  labels.onclick=()=>showLabels(!shell.classList.contains('with-text'));
  function message(kind='',text=''){
    status.className='fl-message '+kind;
    status.innerHTML=kind==='good'?(study&&!study.earned?check:star):kind==='retry'||text?ear:ear+arrow+tap;
    if(kind==='good'){
      if(pictures)status.append(photo(target));
      else {const swatch=document.createElement('i');swatch.style.backgroundColor=target.color;status.append(swatch);}
    }
    if(text){const label=document.createElement('span');label.dir='auto';label.textContent=text;status.append(label);}
    const announcement = kind === 'good'
      ? [target.z, target.tr].filter(Boolean).join(' · ') + ' ✓'
      : (kind === 'retry' ? g.text.flightRetry + ' ' : '') + (text ? text + '. ' : '') + instruction + '.';
    status.setAttribute('aria-label', announcement);
  }
  function listen(){
    if(disposed||g.paused||phase!=='choose')return;
    const current=++replayId;
    message(attempt?'retry':'',attempt ? target.z || target.tr : (g.level===1 ? target.z : ''));
    if(study){
      voice=studyVoice(study,current);
      return;
    }
    const type=g.level===3&&route>0&&!attempt&&target.question?'question':'audio';
    voice=Promise.resolve(g.say(target,type)).then(ok=>{
      if(current===replayId&&!disposed&&phase==='choose'&&ok===false&&!g.paused)message('',target.z||target.tr);
    });
  }
  const wait=ms=>new Promise(resolve=>g.later(resolve,ms));
  async function studyVoice(item,id){
    const active=()=>!disposed&&!signal.aborted&&study===item&&id===replayId;
    try {
      if(item.turn.kind==='intro'){
        const heard=await g.say(target,'intro');
        if(!active())return false;
        if(heard===false){skipStudy();return false;}
        await wait(220);
        if(!active())return false;
      }
      const heard=await g.say(target,'audio');
      if(!active())return false;
      if(heard!==false)return true;
    } catch (_) { /* An unavailable clip must not award a learning step. */ }
    if(active())skipStudy();
    return false;
  }
  function skipStudy(){
    replayId++;
    g.coach.skip(study.turn);
    study=null;phase='skip';updateButtons();
    g.later(next,0);
  }
  function drawCard(){
    const retry=review.findIndex(x=>x.after<=job&&x.card!==previous);
    if(retry>=0)return review.splice(retry,1)[0].card;
    let index=buffer.findIndex(x=>x!==previous);
    if(index<0){buffer.push(...g.shuffle(pool));index=buffer.findIndex(x=>x!==previous);}
    return buffer.splice(index,1)[0];
  }
  function progress(n){
    stars.forEach((icon,i)=>{
      icon.classList.toggle('done',i<n);icon.classList.toggle('pop',i===n-1);
    });
    $('.fl-top').setAttribute('aria-label', format(g.text.flightStars, routes[route].name, n, perLeg));
  }
  function sceneChange(i){
    route=i;perfect=true;
    $('.fl-top strong').textContent=(route+1)+'/3';progress(0);
    if(scene){paintSky();scene.region(route);}
  }
  function conflict(a,b){
    if(a.id===b.id||a.audio===b.audio||a.tr===b.tr||(pictures?a.image===b.image:a.color===b.color))return true;
    const rules=window.LLToolsOptionConflicts;
    if(!rules)return false;
    const left=a.raw||a,right=b.raw||b;
    const clip=card=>rules.findPromptAudioEntry(card.raw||card,card.audio,'isolation');
    return rules.wordsConflictForOptions(left,right,{imageOptions:true,promptRecordingType:'isolation'})||
      rules.promptAudioBlocksOption(clip(a),right,true)||rules.promptAudioBlocksOption(clip(b),left,true);
  }
  function studyGates(turn){
    const card=g.studyCard(turn.word);
    if(!card?.audio||!card.intro||!card.tr||!(pictures?card.image:card.color))return false;
    const row=[card];
    if(turn.choices>1)for(const other of g.shuffle(pool)){
      if(row.some(c=>conflict(c,other)))continue;
      row.push(other);
      if(row.length===turn.choices)break;
    }
    if(row.length!==turn.choices)return false;
    study={turn,earned:false};
    target=card;opts=g.shuffle(row);
    showBadges(max(0,turn.step-1));
    return true;
  }
  function showBadges(n,earned=false){
    badges.forEach((icon,i)=>{
      icon.classList.toggle('done',i<n);
      icon.classList.toggle('pop',earned&&i===n-1);
    });
    $('.fl-study').setAttribute('aria-label',format(g.text.flightStars,instruction,n,3));
  }
  function next(){
    if(disposed||signal.aborted)return;
    const region=floor((job+1)/perLeg);
    if(route!==region)sceneChange(region);
    attempt=0;study=null;
    const turn=g.coach?.due();
    if(turn&&!studyGates(turn))g.coach.skip(turn);
    if(!study){
      job++;
      previous=target=drawCard();
      const count=min(pool.length,g.level+1);
      opts=g.shuffle([target,...g.shuffle(pool.filter(c=>c!==target)).slice(0,count-1)]);
    }
    shell.classList.toggle('studying',!!study);
    for(const light of glints)light.style.display='none';
    slots.classList.remove('passing');
    phase='choose';entered=g.now();selected=-1;aim=-1;drag=null;disabled.clear();
    slots.textContent='';
    buttons=opts.map((card,i)=>{
      const btn=document.createElement('button');btn.type='button';btn.className='fl-gate';btn.dataset.gate=i;
      btn.setAttribute('aria-label',(i+1)+' · '+card.tr);btn.setAttribute('aria-keyshortcuts',String(i+1));
      btn.innerHTML='<i class="fl-flag" aria-hidden="true"></i><span><b>'+(i+1)+'</b><em dir="auto"></em></span>';
      if(pictures){
        const img=photo(card),item=study;
        if(item&&card===target)img.onerror=()=>{
          if(!disposed&&item===study&&(phase==='choose'||phase==='holding'))skipStudy();
        };
        btn.lastElementChild.before(img);
      }
      btn.querySelector('em').textContent=card.tr;
      btn.addEventListener('click',()=>{if(!drag)choose(i);});
      btn.addEventListener('pointerenter',e=>{if(!drag&&e.pointerType==='mouse'&&phase==='choose'&&!disabled.has(i))steer(i);});
      btn.addEventListener('pointerleave',e=>{if(!drag&&e.pointerType==='mouse'&&phase==='choose'&&aim===i)steer(-1);});
      btn.addEventListener('focus',()=>{if(phase==='choose')steer(i);});
      slots.append(btn);return btn;
    });
    layout();scene?.colors(opts);updateButtons();
    // Mount the entire hit area before the first sample. No gesture is gated
    // by a voice promise, an entrance animation or a second prompt.
    slots.style.visibility='visible';
    listen();
  }
  function updateButtons(){
    buttons.forEach((b,i)=>{
      b.disabled=phase!=='choose'||disabled.has(i);
      b.classList.toggle('miss',disabled.has(i));
      b.classList.toggle('active',i===aim&&!disabled.has(i)&&phase==='choose');
      b.firstElementChild.textContent=disabled.has(i)?'×':'';
    });
  }
  function steer(i){aim=i;updateButtons();}
  function fly(){
    phase='flying';flightAt=g.now();updateButtons();
    slots.classList.add('passing');
    buttons[selected].style.visibility='hidden';
    if(g.reduced)slots.style.visibility='hidden';
    g.fx('move');message('good',target.z||target.tr);
    rememberDestination();
  }
  function chooseStudy(i){
    const item=study,speech=voice;
    if(opts[i]!==target){
      attempt++;disabled.add(i);updateButtons();
      g.fx('tap');message('retry',target.z||target.tr);
      // A correction can arrive while the first recording is still playing.
      speech.then(ok=>{
        if(ok&&study===item&&phase==='choose'&&voice===speech)listen();
      });
      return;
    }
    // Acknowledge the tap immediately. Keep the picture visible through the
    // whole introduction and isolation, even on an early first-syllable tap.
    phase='holding';updateButtons();g.fx('tap');
    buttons[i].classList.add('confirmed');
    buttons[i].firstElementChild.textContent='✓';
    speech.then(ok=>{
      if(!ok||disposed||signal.aborted||study!==item)return;
      item.earned=item.turn.kind==='check'&&attempt===0;
      const result=g.coach.settle(item.turn,attempt===0);
      fly();
      g.later(()=>{
        pickup.style.display='none';
        if(item.earned)showBadges(item.turn.step,true);
        g.fx(result.learned?'win':item.earned?'hit':'tap');
      },completeAt);
      g.later(next,completeAt+(result.learned?740:370));
    });
  }
  function choose(i){
    if(i<0||i>=opts.length||phase!=='choose'||disabled.has(i)||g.paused||disposed)return;
    selected=i;drag=null;aim=-1;turnAt=g.now();
    if(study){chooseStudy(i);return;}
    if(target!==opts[i]){
      g.record(target,false,0);g.fx('miss');disabled.add(i);perfect=false;attempt++;
      if(!review.some(x=>x.card===target))review.push({after:job+2,card:target});
      updateButtons();
      // Only the missed gate closes. Other rings accept a correction immediately.
      listen();return;
    }
    const count=job%perLeg+1,leg=count===perLeg,finish=job+1===total;
    fly();
    g.record(target,true,(attempt?50:100)+(leg&&perfect?50:0),attempt>0);
    g.progress(job+1,total);g.coach?.normal();
    g.later(()=>{
      pickup.style.display='none';progress(count);g.fx(leg?'win':'hit');
      if(finish)$('.fl-finish').classList.add('show');
    },completeAt);
    const pause=finish?1150:leg?480:g.reduced?270:160;
    // Do not cut off a long question if the player taps during its first syllable.
    Promise.all([voice,wait(completeAt+pause)]).then(()=>{
      if(disposed)return;
      if(finish){g.finish();return;}
      if(!leg||g.reduced){next();return;}
      phase='fade';veilAt=g.now();drag=null;
      g.later(()=>{sceneChange(route+1);g.later(next,350);},320);
    });
  }
  function rememberDestination(){
    if(study&&!study.earned){landing=null;return;}
    const destination=study?badges[study.turn.step-1]:stars[job%perLeg];
    const box=destination.getBoundingClientRect(),rect=shell.getBoundingClientRect();
    landing={x:box.left-rect.left+box.width/2,y:box.top-rect.top+box.height/2,w:box.width};
  }
  function collect(age,x,y){
    if(!landing||g.reduced||age<430||age>=completeAt)return;
    const f=clamp((age-430)/(completeAt-430)),q=ease(f);
    const size=mix(min(radius,74)*1.03,landing.w,q)*(1+.33*sin(f*PI));
    Object.assign(pickup.style,{display:'block',fontSize:size+'px',left:mix(x,landing.x,q)+'px',top:(mix(y,landing.y,q)-min(H*.12,110)*sin(f*PI))+'px',transform:'translate(-50%,-50%) rotate('+(-24*sin(f*PI))+'deg)'});
  }
  function wingLights(age,px,py,roll){
    if(g.reduced||!study?.earned||phase!=='flying')return;
    const t=clamp((age-160)/810),pulse=sin(PI*t);
    glints.forEach((light,i)=>{
      if(t<=0||t>=1){light.style.display='none';return;}
      const d=(i?1:-1)*wing*.465,size=clamp(wing*.22,21,46);
      const x=px+d*cos(roll),y=py+d*sin(roll);
      Object.assign(light.style,{display:'block',width:size+'px',height:size+'px',opacity:min(1,pulse*2),
        transform:'translate3d('+x+'px,'+y+'px,0) translate(-50%,-50%) rotate('+roll+'rad) scale('+
          (.6+pulse*(.5+.2*sin(t*TAU*3)))+')'});
    });
  }
  function key(e){
    if(disposed||g.paused||e.metaKey||e.ctrlKey||e.altKey||e.repeat)return;
    const k=e.key;
    if(phase!=='choose')return;
    if(['ArrowLeft','ArrowRight','a','A','d','D'].includes(k)){
      e.preventDefault();const d=['ArrowLeft','a','A'].includes(k)?-1:1;
      let i=aim===-1?(d>0?-1:opts.length):aim;
      do{i=(i+d+opts.length)%opts.length;}while(disabled.has(i));
      steer(i);buttons[i].focus({preventScroll:true});
    }else if(/^[1-4]$/.test(k)){e.preventDefault();choose(Number(k)-1);}
    else if(k==='Enter'&&aim!==-1&&(document.activeElement===document.body||shell.contains(document.activeElement))){e.preventDefault();choose(aim);}
  }
  window.addEventListener('keydown',key,{signal});
  function nearGate(x){return clamp(Math.round((x-W*.5)/gap+(opts.length-1)*.5),0,opts.length-1);}
  function startDrag(e){
    if(phase!=='choose'||g.paused||drag||(e.button??0)!==0)return;
    const rect=shell.getBoundingClientRect(), x=e.clientX-rect.left, y=e.clientY-rect.top;
    const onGate=phase==='choose'&&e.target.closest('.fl-gate');
    if(phase==='choose'&&!onGate&&Math.abs(y-planeY)>wing*.38)return;
    drag={id:e.pointerId??e.identifier??'mouse',x,y,moved:false,gate:onGate?Number(onGate.dataset.gate):-1};
    if(onGate)steer(drag.gate);
    if(e.pointerId!==undefined&&shell.hasPointerCapture&&e.isTrusted)shell.setPointerCapture(e.pointerId);
  }
  function moveDrag(e){
    if(!drag||(e.pointerId??e.identifier??'mouse')!==drag.id||g.paused)return;
    const r=shell.getBoundingClientRect(),x=e.clientX-r.left,y=e.clientY-r.top;
    if(abs(x-drag.x)+abs(y-drag.y)>10)drag.moved=true;
    if(drag.moved)steer(nearGate(x));
  }
  function endDrag(e){
    if(!drag||(e.pointerId??e.identifier??'mouse')!==drag.id)return;
    moveDrag(e);
    const d=drag;drag=null;
    const r=shell.getBoundingClientRect();
    if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom){steer(-1);return;}
    choose(d.moved?aim:d.gate);
  }
  function stopDrag(){drag=null;steer(-1);}
  shell.addEventListener('pointerdown',startDrag,{signal});
  shell.addEventListener('pointermove',moveDrag,{signal});
  shell.addEventListener('pointerup',endDrag,{signal});
  shell.addEventListener('pointercancel',stopDrag,{signal});
  // Some hybrid browsers emit pointer events for touch but only legacy mouse
  // events for mouse input. A single active ID keeps both streams from scoring.
  shell.addEventListener('mousedown',startDrag,{signal});
  window.addEventListener('mousemove',moveDrag,{signal});
  window.addEventListener('mouseup',endDrag,{signal});
  shell.addEventListener('touchstart',e=>{if(!drag)startDrag(e.changedTouches[0]);},{signal,passive:true});
  shell.addEventListener('touchmove',e=>{for(const t of e.changedTouches)moveDrag(t);},{signal,passive:true});
  shell.addEventListener('touchend',e=>{for(const t of e.changedTouches)endDrag(t);},{signal,passive:true});
  shell.addEventListener('touchcancel',stopDrag,{signal,passive:true});
  g.replay(()=>{if(phase==='choose')listen();});
  g.pause(paused=>{
    shell.classList.toggle('fl-paused',paused);
    drag=null;
    // The host freezes Web Audio and timers together, so both parts resume
    // from the same sample without replacing an in-progress introduction.
    if(study)return;
    if(paused){replayId++;return;}
    if(phase==='choose')listen();
  });
  function layout(){
    const portrait=W/H<.9;
    F=H/(2*Math.tan(PI*23/180));
    gap=opts.length===2?min(W*.442,H*.486):opts.length===4?min(W*.24,H*.351):min(W*.302,H*.395);
    radius=min(gap*(opts.length===2?.36:.396),H*.127);
    Y=H*(portrait?.391:H<440?.357:.399);
    if(opts.length===1){
      gap=min(W*.82,H*.68);
      radius=min(W*.315,H*(portrait?.176:.152));
    }
    planeY=H*(portrait?.697:.724);
    wing=min(W*.57,H*(H<370?.352:.414));
    buttons.forEach((b,i)=>{
      Object.assign(b.style,{left:gateX(i)+'px',top:Y+'px',width:max(56,radius*2.23)+'px',height:max(56,radius*2.23)+'px'});
      b.lastElementChild.style.top='calc(50% + '+(radius+(H<370?0:5))+'px)';
      b.lastElementChild.style.maxWidth=gap*.99+'px';
      b.lastElementChild.classList.toggle('long',(opts[i].tr.length>10&&gap<175)||gap<98);
      b.lastElementChild.style.fontSize=opts[i].tr.length>10||gap<98?clamp(gap/9.8,10,18)+'px':'';
    });
  }
  const gateX=i=>W*.5+gap*(i-(opts.length-1)*.5);
  function resize(){
    W=max(1,shell.clientWidth);H=max(1,shell.clientHeight);layout();
    paintSky();scene?.resize();if(phase==='flying')rememberDestination();
  }
  function paintSky(){
    if(route<0)return;
    const p=routes[route],ctx=sky.getContext('2d'),rnd=random(seed+route);
    sky.width=W;sky.height=H;
    const bg=ctx.createLinearGradient(0,0,0,H*.47);
    p.sky.forEach((color,j)=>bg.addColorStop([0,.42,.82][j],color));
    ctx.fillStyle=bg;ctx.fillRect(0,0,W,H);
    if(route===2){
      for(let j=0;j<100;j++){
        ctx.beginPath();ctx.fillStyle='rgba(255,255,250,'+(.3+rnd()*.7)+')';
        ctx.arc(W*rnd(),H*.205*rnd(),rnd()*1.35,0,TAU);ctx.fill();
      }
    }
    const x=W*.815,y=H*.135,r=min(W*.069,H*.054);
    const glow=ctx.createRadialGradient(x,y,r*.86,x,y,r*3.6);
    glow.addColorStop(0,p.sun+'ad');glow.addColorStop(1,p.sun+'00');
    ctx.fillStyle=glow;ctx.fillRect(0,0,W,H);ctx.fillStyle=p.sun;
    ctx.beginPath();ctx.arc(x,y,r,0,TAU);ctx.fill();
    ctx.fillStyle=p.sun+'47';ctx.beginPath();ctx.arc(x,y,r*1.23,0,TAU);ctx.fill();
    ctx.fillStyle='#fff6';
    for(let i=0;i<16;i++){
      ctx.beginPath();ctx.ellipse(W*rnd(),H*(.055+rnd()*.19),(.012+rnd()*.05)*W,1+H*rnd()*.003,-.045,0,TAU);ctx.fill();
    }
  }
  // A single flight path controls both renderers. During transit the selected hoop
  // grows around the advancing plane. Steering banks first, levels before contact.
  function pose(t,dt){
    const moving=phase==='flying'||phase==='fade',age=t-flightAt;
    const u=moving?clamp(age/920):0, bank=moving?sin(u*TAU):0;
    const active=moving?selected:aim,dir=active<0?0:active-(opts.length-1)*.5;
    const wind=g.reduced?0:1;
    const dx=dir*gap*(moving?.39*sin(u*PI):drag?.78:.26);
    const oldX=xPlane;
    xPlane=moving?dx:mix(xPlane,dx,1-Math.exp(-dt*.009));
    lean=mix(lean,moving?dir*bank:clamp((xPlane-oldX)/max(1,dt)*3,-1,1),1-Math.exp(-dt*.019));
    if(!g.reduced){clock+=dt*.001;scroll+=dt*(.0042+.018*(moving?sin(PI*u):0));}
    const roll=wind*(lean*.48+sin(clock*1.7)*.032);
    const py=planeY+wind*(sin(clock*2.4)*H*.007-H*.096*sin(PI*u));
    const px=.5*W+wind*xPlane;
    const entry=g.reduced?1:ease((t-entered)/380);
    const gates=opts.map((c,i)=>{
      const on=aim===i&&phase==='choose', chosen=i===selected;
      let x=gateX(i),y=Y,r=radius*(on?1.055:1);
      let visible=true;
      if(!moving&&chosen&&disabled.has(i))x+=wind*min(12,r*.1)*sin((t-turnAt)*.03)*clamp(1-(t-turnAt)/500);
      if(moving){
        if(g.reduced){visible=false;}
        else{
          const e=ease(u),m=1/(1-u*.99);
          x=chosen?mix(x,px,ease(u/.78)):mix(x,px,e)+(i-selected)*gap*(m-1);
          y=mix(y,py,ease(u/.82));r*=m;
          visible=u<.99&&x+r>0&&x-r<W;
          // Keep unchosen pictures on their actual hoops as they pass the
          // wingtips. The selected gate opens immediately for the plane.
          if(!chosen){
            const button=buttons[i];
            button.style.opacity=clamp((.8-u)/.23);
            if(u<.8)button.style.transform='translate3d('+(x-gateX(i))+'px,'+(y-Y)+
              'px,0) translate(-50%,-50%) scale('+m+')';
          }
        }
      } else r*=.74+.26*entry;
      return {x,y,r,visible,muted:disabled.has(i),on,card:c,chosen};
    });
    if(moving)collect(age,mix(gateX(selected),px,.63),mix(Y,py,.61));
    wingLights(age,px,py,roll);
    const flash=t-veilAt;
    const veil=(veilAt>=0&&flash<670&&!g.reduced)?(flash<320?ease(flash/320):1-ease((flash-320)/350)):0;
    if(veil!==veilOpacity){$('.fl-veil').style.opacity=veilOpacity=veil;}
    return {px,py,roll,u,dir,gates,age,moving,wind};
  }
  function view3D(T,gl){
    const scene3=new T.Scene(),camera=new T.PerspectiveCamera(46,W/H,.1,215);
    const renderer=new T.WebGLRenderer({canvas,context:gl,alpha:true,antialias:true,powerPreference:'low-power'});
    renderer.setClearColor(0x000000,0);
    scene3.add(camera);
    const hemi=new T.HemisphereLight(0xfff8e8,0x8198bb,1.95);
    const sun=new T.DirectionalLight(0xffeed5,2.28);
    sun.position.set(7,11,3);scene3.add(sun,hemi);
    const rim=new T.DirectionalLight(0xffe2c3,1.42);rim.position.set(-4,6,-9);scene3.add(rim);
    const assets=new Set(),cache=new Map();
    const track=x=>{assets.add(x);return x;};
    function mat(c,unlit=false){
      if(c?.isMaterial)return c;
      const k=c+'_'+unlit;
      if(!cache.has(k))cache.set(k,track(unlit?new T.MeshBasicMaterial({color:c}):new T.MeshLambertMaterial({color:c})));
      return cache.get(k);
    }
    const obj=(parent,x=0,y=0,z=0)=>{
      const o=new T.Group();o.position.set(x,y,z);parent.add(o);return o;
    };
    const outline=new T.Shape(starPoints.map(([x,y])=>new T.Vector2(x,y)));
    const geos={
      star:track(new T.ShapeGeometry(outline)),
      box:track(new T.BoxGeometry(1,1,1)),ball:track(new T.SphereGeometry(1,20,14)),
      puff:track(new T.SphereGeometry(1,9,6)),rock:track(new T.DodecahedronGeometry(1,0)),
      roof:track(new T.CylinderGeometry(.09,1,1,4,1).rotateY(PI/4)),
      pine:track(new T.ConeGeometry(1,1,7)),pole:track(new T.CylinderGeometry(1,1,1,12)),
      tower:track(new T.CylinderGeometry(.67,1,1,9)),disc:track(new T.CylinderGeometry(1,1,1,32).rotateX(PI/2)),
      ring:track(new T.TorusGeometry(.805,.182,10,64)),piping:track(new T.TorusGeometry(1,.034,6,56)),
      wing:track(new T.CapsuleGeometry(1,5.2,6,24).rotateZ(PI/2)),
      cuff:track(new T.CylinderGeometry(1,1,1,24).rotateZ(PI/2)),
      fuselage:track(new T.LatheGeometry([ [.4,-1.56],[.432,-1.3],[.456,-.74],[.448,-.25],[.407,.12],[.336,.56],[.205,1.12],[.13,1.58],[.056,1.88],[0,1.91] ].map(([r,z])=>new T.Vector2(r,z)),28).rotateX(PI/2))
    };
    function mesh(parent,geo,col,x=0,y=0,z=0,sx=1,sy=sx,sz=sx,rx=0,ry=0,rz=0){
      const m=new T.Mesh(geos[geo]||geo,mat(col));m.position.set(x,y,z);m.scale.set(sx,sy,sz);m.rotation.set(rx,ry,rz);parent.add(m);return m;
    }
    const screen=obj(camera);
    const cRed=0xe32628,cRed2=0xa91721,ivory=0xfff7db,gold=0xffb224,ink=0x212c42,rubber=0x2b2a3b;
    // Toy aerobatic plane, pilot in a leather flying cap, a silk scarf and moving prop.
    const plane=obj(screen),body=obj(plane);
    const box=(p,c,...v)=>mesh(p,'box',c,...v), ball=(p,c,...v)=>mesh(p,'ball',c,...v);
    mesh(body,'fuselage',cRed,0,.067,0,1,.935,1,-.039);
    mesh(body,'disc',gold,0,.04,-1.46,.435,.43,.29);
    mesh(body,'disc',ink,0,.04,-1.636,.353,.35,.078);
    ball(body,gold,0,.04,-1.71,.208,.21,.2);
    const prop=obj(body,0,.04,-1.83);
    for(let k=0;k<3;k++){
      const axle=obj(prop);axle.rotation.z=k*TAU/3;
      ball(axle,ink,0,.565,0,.084,.565,.032);
      ball(axle,ivory,0,1.05,0,.05,.106,.04);
    }
    for(const sign of [-1,1]){
      const w=obj(body,sign*1.184,-.045,-.37);w.rotation.z=sign*.05;
      mesh(w,'wing',cRed,0,0,0,.33,.094,.543);
      for(let k=0;k<2;k++)mesh(w,'cuff',ivory,sign*(.545+.232*k),0,0,.144,.097,.547);
      box(w,cRed2,sign*.34,.057,.424,1.18,.014,.014);
      // The wing badges match the five-pointed stars in the route counter.
      mesh(w,'disc',ivory,sign*.075,.093,0,.264,.264,.015,PI/2);
      mesh(w,'disc',cRed2,sign*.075,.104,0,.219,.219,.016,PI/2);
      mesh(w,'star',ivory,sign*.075,.117,0,.191,.191,.191,-PI/2);
      box(body,rubber,sign*.414,-.382,-.65,.062,.776,.064,-.119,0,sign*.516);
      mesh(body,'pole',rubber,sign*.606,-.662,-.645,.191,.158,.191,0,0,PI/2);
      mesh(body,'pole',gold,sign*.606,-.662,-.645,.096,.18,.096,0,0,PI/2);
      ball(body,gold,sign*2.303,.019,-.367,.073,.062,.075);
    }
    // Cockpit saddle, small curved windscreen, headset and stitching.
    ball(body,ink,0,.36,-.21,.38,.124,.486);
    ball(body,0xb0e9ed,0,.4,-.552,.345,.27,.152);
    ball(body,0x8b4234,0,.52,-.161,.318,.307,.266);
    const head=obj(body,0,.74,-.182);
    ball(head,0x753529,0,0,0,.337,.338,.326);
    ball(head,0x4c2621,0,.01,0,.344,.087,.336);
    ball(head,0xd79a51,0,0,0,.029,.344,.33);
    for(const s of [-1,1]){
      ball(head,0xd47b3d,s*.29,-.064,.017,.104,.152,.142);
      ball(head,gold,s*.357,-.064,.021,.061,.108,.109);
      ball(head,ink,s*.21,.053,-.218,.143,.125,.093);
      ball(head,0x85cddd,s*.21,.053,-.243,.124,.096,.093);
    }
    ball(body,gold,0,.494,-.055,.342,.123,.279);
    const silk=track(new T.BufferGeometry()),vertices=new T.Float32BufferAttribute(new Float32Array(6*15),3);
    const indices=[];
    for(let i=0;i<28;i+=2)indices.push(i,i+1,i+2,i+2,i+1,i+3);
    silk.setAttribute('position',vertices);silk.setIndex(indices);
    const scarf=mesh(body,silk,track(new T.MeshLambertMaterial({color:gold,side:T.DoubleSide})));
    scarf.frustumCulled=false;
    mesh(body,'wing',cRed,0,.164,1.436,.221,.066,.305);
    for(const s of [-1,1])mesh(body,'cuff',ivory,s*.497,.164,1.436,.128,.069,.31);
    for(const [start,end,col] of [[0,.347,cRed],[.347,.473,ivory],[.473,1,cRed2]]){
      mesh(body,track(new T.SphereGeometry(1,24,8,0,TAU,start*PI,(end-start)*PI)),col,0,.351,1.55,.093,.451,.354,.408);
    }
    ball(body,gold,0,.152,1.856,.091,.091,.123);
    // Batch the rigid details in each coordinate system, keeping the scarf,
    // propeller and head free to move independently.
    function batchDetails(parent,exceptions=[]){
      const batches=new Map();
      function walk(node){
        if(exceptions.includes(node))return;
        if(node.isMesh&&node.material.isMeshLambertMaterial){
          if(!batches.has(node.geometry))batches.set(node.geometry,[]);
          batches.get(node.geometry).push(node);
        }else node.children.forEach(walk);
      }
      parent.updateWorldMatrix(true,true);
      const inverse=parent.matrixWorld.clone().invert();
      walk(parent);
      for(const [geo,parts] of batches){
        if(parts.length<2)continue;
        const inst=track(new T.InstancedMesh(geo,mat(0xffffff),parts.length));
        parts.forEach((part,i)=>{
          inst.setMatrixAt(i,new T.Matrix4().multiplyMatrices(inverse,part.matrixWorld));
          inst.setColorAt(i,part.material.color);
          part.removeFromParent();
        });
        parent.add(inst);
      }
    }
    batchDetails(body,[head,prop,scarf]);batchDetails(head);batchDetails(prop);
    // The hoops use an unlit centre band so sunset lighting never changes the answer.
    const hoopColors=[],hoops=[];
    for(let i=0;i<4;i++){
      const hoop=obj(screen);hoops.push(hoop);
      const band=track(new T.MeshBasicMaterial({color:0xffffff}));hoopColors.push(band);
      mesh(hoop,'ring',band);
      for(const s of [.602,1]){
        mesh(hoop,'piping',ink,0,0,-.026,s*1.045,s*1.045,2.05);
        mesh(hoop,'piping',mat(ivory,true),0,0,.028,s,s,1.68);
      }
      for(const sign of [-1,1]){
        box(hoop,ink,sign*.999,0,0,.147,.23,.15);
        box(hoop,gold,sign*1.011,0,.074,.104,.17,.098);
        for(const sy of [-1,1])ball(hoop,ivory,sign*.994,sy*.053,.131,.019);
      }
      // A dark rim and amber bevel keep each pickup legible against the sky.
      const prize=obj(hoop,0,.01,0);hoop.userData.prize=prize;
      mesh(prize,'star',mat(ink,true),0,0,0,.5);
      mesh(prize,'star',mat(0xff9b22,true),0,.01,.01,.416);
      mesh(prize,'star',mat(0xffda3f,true),0,.039,.025,.36);
      mesh(prize,'star',mat(0xfff4a5,true),-.028,.092,.036,.189);
      batchDetails(hoop,[prize]);
    }
    const stroke=track(new T.MeshBasicMaterial({color:0xfff7de,transparent:true,opacity:.63,depthWrite:false}));
    const trails=Array.from({length:2},()=>mesh(screen,'box',stroke));
    const white=mat(ivory,true),goldLit=mat(gold,true);
    const sparks=Array.from({length:18},(_,i)=>mesh(screen,'rock',i%3===0?goldLit:white));
    // Static landscape objects are batched by shape. The same three river sections
    // recycle beneath the camera with contiguous shore vertices at their seams.
    const terrain=obj(scene3),ranges=obj(scene3),props=[];
    const landMat=track(new T.MeshLambertMaterial({vertexColors:true,flatShading:true,side:T.DoubleSide}));
    const instanceMat=track(new T.MeshLambertMaterial({flatShading:true}));
    const regionResources=new Set();
    const temp=x=>{regionResources.add(x);return x;};
    function landBatch(parent){
      const buckets={},points=[],colors=[],dummy=new T.Object3D(),tint=new T.Color();
      function at(shape,color,x,y,z,sx=1,sy=sx,sz=sx,rx=0,ry=0,rz=0){
        dummy.position.set(x,y,z);dummy.scale.set(sx,sy,sz);dummy.rotation.set(rx,ry,rz);dummy.updateMatrix();
        (buckets[shape]||=[]).push([dummy.matrix.clone(),tint.set(color).clone()]);
      }
      function tri(a,b,c,col,lum=1){
        const color=tint.set(col).multiplyScalar(lum);
        points.push(...a,...b,...c);
        for(let i=0;i<3;i++)colors.push(color.r,color.g,color.b);
      }
      function finish(){
        if(points.length){
          const geo=temp(new T.BufferGeometry());
          geo.setAttribute('position',new T.Float32BufferAttribute(points,3));
          geo.setAttribute('color',new T.Float32BufferAttribute(colors,3));
          geo.computeVertexNormals();mesh(parent,geo,landMat);
        }
        for(const [key,list] of Object.entries(buckets)){
          const group=temp(new T.InstancedMesh(geos[key],instanceMat,list.length));
          list.forEach(([matrix,color],i)=>{group.setMatrixAt(i,matrix);group.setColorAt(i,color);});
          parent.add(group);
        }
      }
      return {at,tri,finish};
    }
    const span=48;
    const bend=z=>sin(z*TAU/(span*3)+.2)*3.25+sin(z*TAU/span)*1.28;
    const width=z=>3.56+.62*cos(z*TAU/span*2.0);
    const chunks=[],airships=[];
    function clearRegion(){
      terrain.clear();ranges.clear();props.length=0;chunks.length=0;airships.length=0;
      regionResources.forEach(x=>x.dispose());regionResources.clear();
    }
    function valley(region,rnd,k){
      const group=obj(terrain),p=routes[region],{at,tri,finish}=landBatch(group);
      chunks.push(group);
      const localZ=z=>z+k*span;
      const side=(z,s,r=0)=>bend(localZ(z))+s*(width(localZ(z))+r);
      const height=d=>.335+max(0,d-7)*.216;
      const strip=[0,.59,1.36,7.1,14,27,55],n=24;
      for(let sign of [-1,1]){
        let prevRow;
        for(let j=0;j<=n;j++){
          const z=j*span/n,row=strip.map((d,col)=>[side(z,sign,d),col===0?-.128:height(d)+(col>3?.18*rnd()*d:0),z]);
          if(j>0)for(let col=0;col<row.length-1;col++){
            const color=col===0?p.bank:col===1?p.ground[0]:col>3?p.ground[2]:p.ground[1];
            const a=prevRow[col],b=row[col],c=row[col+1],d=prevRow[col+1];
            tri(a,b,c,color,.88+rnd()*.16);tri(c,d,a,color,.87+rnd()*.16);
          }
          prevRow=row;
        }
        for(let j=0;j<57;j++){
          const z=rnd()*span, d=2.2+rnd()*20, x=side(z,sign,d), y=height(d);
          if(d<9&&((z>12&&z<28)||(k===1&&z>32&&z<41)))continue;
          const h=.94+rnd()*3.4;
          if(region===1&&d>8){
            const b=1.52+rnd()*3;
            at('tower',p.rock,x,y+h*.65,z,b,h*3.2,b);
            at('tower',0xf7ac73,x,y+h*2.16,z,b*.758,h*.29,b*.758);
            continue;
          }
          at('puff',region===2?0x9ab6db:region===1?0xb26548:0x54944e,x-sign*.27,y+.023,z,.46*h,.043,.29*h);
          at('pole',0x805537,x,y+h*.23,z,.068*h,h*.44,.068*h);
          if(rnd()<.3&&region!==2){
            at('rock',rnd()>.51?p.bush:0xb4c948,x,y+h*.67,z,h*.38,h*.48,h*.36);
          }else{
            at('pine',p.pine,x,y+h*.48,z,h*.305,h*.66,h*.305);
            at('pine',region===2?0xf4f8ff:0x399574,x,y+h*.765,z,h*.245,h*.635,h*.245);
            if(region===2)at('pine',p.pine,x,y+h*.876,z,h*.163,h*.47,h*.163);
          }
        }
        for(let j=0;j<24;j++){
          const z=rnd()*span, x=side(z,sign,rnd()*.96-.12);
          const b=.145+rnd()*.419;
          at('rock',j%2?p.rock:p.bank,x,.081,z,b*1.6,b,b,.1,rnd()*PI);
        }
        for(let j=0;j<4;j++){
          const z=13+3.61*j, d=2.82+rnd()*3.38,x=side(z,sign,d),y=.34,b=.695+rnd()*.45;
          at('puff',region===2?0x9cb5c6:region===1?0xa45140:0x679c46,x-.575*b,y+.023,z-.468*b,1.86*b,.051,1.49*b);
          at('box',j%2===1?0xffda9c:ivory,x,y+b*.6,z,b*1.83,b*1.2,b*1.92);
          at('box',0x80513c,x,y+b*1.15,z,b*1.853,b*.13,b*1.984);
          at('roof',region===2?0xe8f4fd:[0xa63e2e,0xa83d27,0x785048,0xcb622e][(j+k)%4],x,y+b*1.65,z,b*1.86,b*.96,b*1.94);
          at('box',0x7e4237,x+b*.46,y+b*1.84,z,b*.26,b*.94,b*.28);
          at('box',0x53333a,x+b*.46,y+b*2.311,z,b*.343,b*.083,b*.357);
          at('box',0x744b38,x-sign*b*.928,y+b*.389,z,b*.068,b*.774,b*.382);
          for(const s of [-1,1]){
            at('box',region===2?0xffc35a:0x334764,x+s*b*.396,y+b*.678,z+b*.97,b*.335,b*.426,b*.05);
            at('box',region===2?0xffc35a:0x334764,x-sign*b*.925,y+b*.687,z+s*b*.515,b*.06,b*.445,b*.356);
          }
        }
      }
      at('box',p.water,0,-.135,span/2,35,.267,span+.05);
      for(let j=0;j<54;j++){
        const z=rnd()*span;
        at('box',j%4===0?0xfafadb:0x8be3df,bend(localZ(z))+(rnd()*2-1)*3,.023,z,.097+rnd()*.935,.018,.035+rnd()*.08,0,rnd()*.13);
      }
      // Timber viaducts, lighthouse lookout and working windmills.
      const z=5,x=bend(localZ(z));
      at('box',0xba8153,x,.684,z,13,.41,1.231);
      for(const s of [-1,1]){
        at('box',0x83482c,x,1.225,z+s*.588,13,.128,.143);
        for(let j=-5;j<=5;j++)at('box',0x8a573b,x+j,.72,z+s*.587,.128,1.168,.142);
      }
      const sign=k%2===0?-1:1,lx=side(36,sign,3.25);
      at('puff',region===2?0x9cb5c6:region===1?0xa45140:0x679c46,lx-.43,.37,35.57,1.89,.047,1.51);
      at('tower',ivory,lx,2.536,36,1.2,4.56,1.19);
      at('pine',0xbf3430,lx,5.468,36,1.12,1.433,1.12);
      at('box',ink,lx,1.115,37.13,.582,1.52,.17);
      at('box',gold,lx,3.17,36.932,.368,.678,.11);
      if(k===1){
        at('pole',cRed,lx,3.81,36,.943,.595,.943);
        at('pole',gold,lx,4.77,36,1.09,.29,1.09);
      }else{
        const fan=obj(group,lx,4.16,37.177);props.push(fan);
        for(let j=0;j<4;j++){
          const bar=obj(fan);bar.rotation.z=j*PI/2;
          box(bar,0x763d2e,0,1.437,0,.118,2.985,.113);
          box(bar,ivory,-.223,1.831,0,.441,2.255,.081);
          box(bar,cRed,-.223,2.632,.025,.44,.277,.094);
        }
        ball(fan,gold,0,0,.172,.232,.224,.143);
      }
      finish();
    }
    function horizon(region,rnd){
      const p=routes[region],{at,tri,finish}=landBatch(ranges);
      // Jagged snowy saddles instead of cones. The central low saddle keeps the
      // view down the river open. Perspective haze separates the ridgelines.
      for(let k=0;k<2;k++){
        const z=-93+27*k;
        for(let j=-11;j<=11;j++){
          const x=j*10+(k?4:0),w=9+rnd()*11,h=7+(abs(x)<12?2:8)+rnd()*10-k*6;
          const tip=[x,h,z],snowline=mix(h,0,region===2?.52:.27);
          const foot=[],snow=[];
          for(let a=0;a<8;a++){
            const f=a*TAU/8,depth=w*(.7+rnd()*.4),d=region===1?.58:.34;
            foot.push([x+cos(f)*depth,-2,z+sin(f)*depth]);
            snow.push([x+cos(f)*depth*d,snowline+(rnd()-.5)*3,z+sin(f)*depth*d]);
          }
          for(let a=0;a<8;a++){
            const b=(a+1)%8;
            const shade=.68+rnd()*.38;
            tri(foot[a],foot[b],snow[b],k?p.base:p.peak,shade);
            tri(foot[a],snow[a],snow[b],k?p.base:p.peak,shade);
            tri(snow[a],snow[b],tip,(region===2||!k&&region===0)&&h>15?0xf1faff:p.peak,shade+.085);
          }
        }
      }
      for(let j=0;j<13;j++){
        const x=(j-6)*9.8,y=14.5+rnd()*4,z=-32-rnd()*33,r=1.1+rnd()*1.6;
        for(let k=0;k<6;k++)at('puff',region===2?0xffbfd8:0xfff6eb,x+r*(k-2.5)*.785,y+r*.49*sin(k*.615),z+rnd(),r*(1+rnd()*.25),r*(.32+.64*sin(k*.615)),r);
      }
      finish();
      for(let j=0;j<2;j++){
        const balloon=obj(ranges);
        const col=region===2?0xff9c58:j?0xf6b623:0xd9422b;
        for(let k=0;k<10;k++){
          const geom=temp(new T.SphereGeometry(1,4,14,k*TAU/10,TAU/10,0,PI*.8));
          mesh(balloon,geom,k%2?col:ivory,0,0,0,1,1.161,1);
        }
        mesh(balloon,'tower',col,0,-1.085,0,.625,.4,.625,PI);
        for(const s of [-1,1])box(balloon,ink,s*.289,-1.423,0,.037,.52,.042,0,0,-s*.21);
        box(balloon,0x89543a,0,-1.782,0,.541,.421,.543);
        box(balloon,gold,0,-1.626,0,.578,.098,.58);
        airships.push(balloon);
      }
    }
    function region(i){
      clearRegion();
      const rnd=random((seed+i*481)%2147483646+1),p=routes[i];
      scene3.fog=new T.Fog(p.fog,9,118);
      sun.color.set(p.key);hemi.color.set(i===2?0xffe7f9:0xfff6e4);
      for(let k=0;k<3;k++)valley(i,rnd,k);
      horizon(i,rnd);
    }
    function colors(cards){cards.forEach((c,i)=>hoopColors[i].color.set(ringColor(c)));}
    let maxPixels=1150000;
    function resize(){
      renderer.setPixelRatio(min(window.devicePixelRatio||1,1.8,Math.sqrt(maxPixels/(W*H))));
      renderer.setSize(W,H,false);camera.aspect=W/H;camera.updateProjectionMatrix();
    }
    function place(o,x,y,r,depth){
      const unit=depth/F;
      o.position.set((x-.5*W)*unit,(.5*H-y)*unit,-depth);o.scale.setScalar(r*unit);
    }
    let lastTime=0,slows=0;
    function render(v){
      const {px,py,roll,u,gates,moving,age,wind}=v, t=clock;
      if(!g.reduced&&lastTime>0&&t-lastTime>.048&&++slows>18&&maxPixels>580000){
        maxPixels=580000;slows=0;resize();
      }
      lastTime=t;
      camera.position.set(.83*sin(scroll*.083)+wind*xPlane/max(W,1)*3.88,9.8+wind*.155*sin(t*.8),0);
      camera.rotation.set(-.211+wind*.014*sin(u*PI),wind*.026*sin(scroll*.064),roll*.061,'YXZ');
      chunks.forEach((chunk,k)=>chunk.position.z=(k*span+scroll)%(span*3)-span*3);
      props.forEach((fan,k)=>fan.rotation.z=t*(-.76-k*.26));
      airships.forEach((a,j)=>{
        const distance=27+j*10,screenX=j?.166:.68;
        const scale=min(W,H)*distance/F*(j?.026:.039);
        a.position.set((screenX-.5+.052*sin(t*.13+2*j))*W*distance/F,11.49+(j?.88:1.17)+sin(t*.61+j)*.267,-distance);
        a.rotation.z=sin(t*.75+j)*.076;a.scale.setScalar(scale);
      });
      place(plane,px,py,wing/4.77,4.5);
      body.rotation.set(.424+wind*.106*sin(u*TAU),-.41*roll+wind*.066*sin(t*1.79),-roll,'ZXY');
      prop.rotation.z=42*t;
      head.rotation.y=roll*-.77+.124*sin(t*1.51);
      for(let k=0;k<15;k++){
        const m=k/14,wave=wind*m*sin(m*6-t*10.15);
        for(let j=0;j<2;j++){
          const s=j===0?1:-1;
          vertices.setXYZ(k*2+j,.137+m*(.404+roll*.435)+s*.098,.532+.181*m+(.091+.024*s)*wave,.062+m*1.24-s*.039);
        }
      }
      vertices.needsUpdate=true;silk.computeVertexNormals();
      hoops.forEach((hoop,i)=>{
        const gate=gates[i];
        hoop.visible=!!gate&&gate.visible;
        if(!hoop.visible)return;
        place(hoop,gate.x,gate.y,gate.r,mix(9.1,.42,ease((u-.54)/.45)));
        hoop.rotation.z=wind*.035*sin(i*1.5+t*1.2);
        const prize=hoop.userData.prize;
        prize.visible=!gate.muted&&(!moving||gate.chosen&&age<430);
        prize.position.y=wind*.042*sin(t*2.1+1.23*i);
        prize.rotation.z=wind*.086*sin(t*2+i);
        prize.scale.setScalar(moving?1-.39*ease(age/430):1);
      });
      trails.forEach((trail,i)=>{
        const sign=i*2-1,delta=.48*wing*sign;
        trail.visible=!g.reduced;
        const unit=4.73/F;
        const stretch=wing*(.25+sin(u*PI)*.33);
        trail.position.set((px+.99*delta-W*.5)*unit,(H*.5-py-delta*roll-stretch*.5)*unit,-4.73);
        trail.scale.set(wing*.006*unit,stretch*unit,.008);
        trail.rotation.z=roll*.23+sign*.11;
      });
      const progress=(age-560)/820;
      sparks.forEach((s,i)=>{
        s.visible=!g.reduced&&moving&&progress>=0&&progress<1;
        if(!s.visible)return;
        const theta=i*TAU/18,k=sin(progress*PI)*.009*H;
        const r=(.08+progress*.34)*(i%2?.74:1)*min(W,H);
        place(s,px+r*cos(theta),py+r*sin(theta)-progress*.128*H,k,3.912);
        s.scale.y*=2.14;s.rotation.set(t*8,i*4,t*4+theta);
      });
      renderer.render(scene3,camera);
    }
    function dispose(){
      clearRegion();assets.forEach(x=>x.dispose());assets.clear();renderer.dispose();
      if(!gl.isContextLost())renderer.forceContextLoss();
    }
    return {render,region,colors,resize,dispose};
  }
  // Non-WebGL route. Uses the exact same hit areas, prompt sequence, timing,
  // progress and feedback. Also used after context loss on constrained devices.
  function view2D(){
    const c=canvas.getContext('2d');
    function poly(color,pts){
      c.fillStyle=color;c.beginPath();pts.forEach(([x,y],j)=>j?c.lineTo(x,y):c.moveTo(x,y));c.closePath();c.fill();
    }
    function oval(color,x,y,rx,ry=rx){
      c.fillStyle=color;c.beginPath();c.ellipse(x,y,rx,ry,0,0,TAU);c.fill();
    }
    function render(v){
      const p=routes[route],{px,py,roll,gates}=v;
      c.clearRect(0,0,W,H);
      const ink='#17334b',cream='#fffaf1';
      const grd=c.createLinearGradient(0,H*.33,0,H);grd.addColorStop(0,p.sky[2]);grd.addColorStop(1,['#57b497','#d27d58','#8ab0cb'][route]);
      c.fillStyle=grd;c.fillRect(0,H*.33,W,H*.67);
      for(let i=-1;i<12;i++){
        const x=W*(i*.114+.028*sin(clock*.051)),y=H*(.224+.103*sin(i*6.98));
        poly(['#7caaba','#d38077','#7d74a4'][route],[[x-W*.183,.486*H],[x,y],[x+W*.16,.486*H]]);
        poly(['#96c2d9','#ffa16d','#b0a4ce'][route],[[x+W*.05,.486*H],[x,y],[x+W*.16,.486*H]]);
        if(route!==1)poly(cream,[[x-.037*W,mix(y,H*.486,.202)],[x,y],[x+.032*W,mix(y,H*.486,.201)],[x+.008*W,mix(y,H*.486,.122)]]);
      }
      c.fillStyle=['#91c85b','#df8a54','#e8ecff'][route];c.fillRect(0,H*.46,W,H*.54);
      const margins=[[],[]];
      for(let j=0;j<=48;j++){
        const f=j/48,y=H*(.46+f*.54),x=W*(.5+.129*f*sin(f*7.5-scroll*.133)),d=W*(.034+f*.165);
        margins[0].push([x-d,y]);margins[1].push([x+d,y]);
      }
      poly('#42b8cb',margins[0].concat(margins[1].reverse()));
      for(let j=0;j<36;j++){
        const f=(.12178*j+scroll*.017)%1,side=j%2?1:-1,y=H*(.454+.62*f),x=W*(.5+side*(.195+.212*f+.124*sin(j*1.75))),r=H*(.016+.068*f);
        oval('#1b4b5080',x,y,r*.68,r*.173);
        c.fillStyle='#864b32';c.fillRect(x-r*.096,y-r*.5,r*.17,r*.44);
        poly(['#2a8159','#477869','#205361'][route],[[x-r*.61,y-r*.25],[x,y-r*1.91],[x+r*.61,y-r*.25]]);
        if(route===2)poly(cream,[[x-r*.42,y-r*.93],[x,y-r*1.91],[x+r*.42,y-r*.93]]);
      }
      for(const a of gates)if(a.visible){
        c.save();c.translate(a.x,a.y);c.scale(a.r,a.r);
        for(const [r,w,k] of [[.813,.478,ink],[.813,.421,cream],[.813,.317,ringColor(a.card)]]){
          c.strokeStyle=k;c.lineWidth=w;c.beginPath();c.arc(0,0,r,0,TAU);c.stroke();
        }
        if(!a.muted&&(!v.moving||a.chosen&&v.age<430)){
          const shape=(col,size,dy=0)=>poly(col,starPoints.map(([x,y])=>[x*size,-y*size+dy]));
          shape(ink,.5);shape('#ff9b22',.414,-.01);shape('#ffda3f',.355,-.039);shape('#fff4a5',.184,-.092);
        }
        c.restore();
      }
      c.save();c.translate(px,py);c.rotate(roll);c.scale(wing*.005,wing*.005);
      const red='#eb392f',dark='#9a252a',gold='#ffb900';
      for(const s of [-1,1]){
        oval(ink,20*s,13,5,7);oval(dark,s*52,0,48,14);oval(red,s*52,-3,48,14);
        for(const d of [70,81]){c.fillStyle=cream;c.fillRect(s*d-3,-15,6,24);}
      }
      oval(gold,0,-16,18,13);oval(red,0,2,18,34);oval(ink,0,-11,13,11);oval('#6b3f2c',0,-21,12,12);
      poly(gold,[[-9,-15],[7,-15],[22+sin(clock*8)*3,11],[11,7],[5,-10],[-9,-9]]);
      oval(dark,0,24,31,7);oval(red,0,21,31,7);oval(dark,0,20,5,15);oval(cream,0,25,5,4);
      c.restore();
    }
    return {resize(){const d=min(window.devicePixelRatio||1,1.6);canvas.width=W*d;canvas.height=H*d;c.setTransform(d,0,0,d,0,0);},render,region(){},colors(){},dispose(){}};
  }
  function fallback(){
    const old=canvas;canvas=old.cloneNode(false);old.replaceWith(canvas);
    scene?.dispose();scene=view2D();scene.resize();
    shell.dataset.renderer='canvas';
  }
  let lastStill='';
  function draw(){
    if(disposed||signal.aborted)return;
    frame=requestAnimationFrame(draw);
    if(g.paused)return;
    const now=g.now(),dt=clamp(now-prev,0,90);
    prev=now;
    const poseNow=pose(now,dt);
    if(g.reduced){
      const still=[W,H,phase,attempt,job,aim,shell.dataset.renderer].join('/');
      if(still===lastStill)return;
      lastStill=still;
    }
    scene.render(poseNow);
  }
  function cleanup(){
    if(disposed)return;
    disposed=true;replayId++;cancelAnimationFrame(frame);observer.disconnect();scene?.dispose();
  }
  const observer=new ResizeObserver(resize);
  resize();
  try {
    const gl=window.LLListeningThree&&canvas.getContext('webgl2',{alpha:true,antialias:true,powerPreference:'low-power'});
    if (gl) {
      scene=view3D(window.LLListeningThree,gl);
      shell.dataset.renderer='webgl';
      canvas.addEventListener('webglcontextlost',e=>{if(!disposed){e.preventDefault();fallback();}},{signal});
    }
  } catch (_) { /* A device can deny the renderer even after creating a context. */ }
  if (!scene) fallback();
  scene.resize();observer.observe(shell);
  signal.addEventListener('abort',cleanup,{once:true});
  g.progress(0,total);
  // A saved check may already be due. Give the local lesson's promise a
  // turn to restore its cards before dealing the first ordinary gate.
  const start=()=>{next();draw();};
  if(g.coach?.nearing())g.later(start,0);
  else start();
  return cleanup;
};
