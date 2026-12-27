/* Pazar Yeri · an illustrated listening shop. Everything is drawn locally except the
   LL Tools photographs. Each customer needs the produce packed in spoken order. */
(() => {
  'use strict';
  const repeat = (n, f) => Array.from({length:n}, (_,i) => f(i)).join('');
  const path = (d,fill,attr='') => `<path d="${d}" fill="${fill}" ${attr}/>`;
  const line = (d,c,w=2,a='') => path(d,'none',`stroke="${c}" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round" ${a}`);
  const oval = (cx,cy,rx,ry,f,a='') => `<ellipse cx="${cx}" cy="${cy}" rx="${rx}" ry="${ry}" fill="${f}" ${a}/>`;
  const rect = (x,y,w,h,c,r=0) => `<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="${c}" rx="${r}"/>`;
  const grad = (id,stops,x=0) => `<linearGradient id="mkt${id}" x2="${x}" y2="1">${stops.map((c,i)=>`<stop offset="${i/(stops.length-1)}" stop-color="${c}"/>`).join('')}</linearGradient>`;
  const fill = key => 'url(#mkt' + key + ')';
  const ink = '#452732';
  const symbol = name => `<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">${{
    hear:'<path d="M3 9h4l5-5v16l-5-5H3z" fill="currentColor"/><path d="M16 8q4 4 0 8m3-11q7 7 0 14"/>',
    bulb:'<path d="M9 17c0-4-4-4-4-9a7 7 0 0 1 14 0c0 5-4 5-4 9zM10 21h4"/><path d="M10 9l2 2 2-2"/>',
    tick:'<path d="M4 12l5 5L20 6" stroke-width="3.6"/>',
    cross:'<path d="M6 6l12 12M18 6L6 18" stroke-width="3.6"/>',
    bag:'<path d="M4 8h16l2 13H2zM8 10V6a4 4 0 0 1 8 0v4M8 14l3 3 5-5"/>',
    arrow:'<path d="M2 12h19M14 5l7 7-7 7"/>',
    heart:'<path d="M12 21C-9 7 5-3 12 6c7-9 21 1 0 15Z" fill="currentColor" stroke="none"/>',
    star:'<path d="M12 1l3.4 7.1 7.6 1.1-5.5 5.3 1.3 7.5-6.8-3.6L5.2 22l1.3-7.5L1 9.2l7.6-1.1z" fill="currentColor" stroke="none"/>'
  }[name]}</svg>`;

  // Three lighting setups share silhouettes, so the eye can stay on the speaker.
  const times = [
    ['#67cbd9','#b3e7e7','#ffe6b4','#91bbc2','#73a9a4','#efce67','#a2b848','#429778','#185e5c','#ffbe79'],
    ['#43b6d4','#95e5ed','#fff1bb','#82a5b4','#599799','#f4be52','#94b032','#25826a','#115050','#f08e55'],
    ['#938ac7','#f6a198','#ffdb8e','#b68295','#956884','#f59b4b','#a49347','#596e64','#30465a','#f18542']
  ];
  function village(t) {
    const [hi,mid,lo,far,hill,sunlit,leaf,green,pine,tile]=times[t];
    let seed = 194;
    const rand = n => (seed=seed*16807%2147483647)/2147483647*n;
    const cloud = (x,y,r) => `<g fill="#fff9dd" opacity=".74" transform="translate(${x} ${y}) scale(${r})"><path d="M0 0Q4-9 28-9Q32-23 47-18Q62-48 88-36Q102-32 104-16Q133-20 138-6Q173-7 175 0Z"/><path d="M80 6h74q-16 5-74 0M7 4h30q-30 6-30 0"/></g>`;
    const tree = (x,y,r) => `<g transform="translate(${x} ${y}) scale(${r})">
      ${rect(-4,-73,8,74,'#814832')}${oval(0,-70,19,68,pine)}${oval(-3,-77,16,61,green)}
      ${path('M-17-64Q-22-110 0-138Q-7-112-4-102L-7-106L-8-95Q-16-99-17-64',leaf)}
      ${line('M0 -28v-39m0 26l10-19M0-53l-7-15',pine,2)}</g>`;
    const house = (x,y,r) => `<g transform="translate(${x} ${y}) scale(${r})">
      ${rect(0,-48,100,50,'#ffe5ac')}${rect(66,-48,34,50,t===2?'#ae6670':'#d89160')}${rect(0,-49,100,8,'#a34e363c')}
      ${rect(11,-70,8,18,'#f5d5a1')}${path('M-7-48L15-65H85L107-48Z',tile)}${path('M15-65H85L107-48H65Z','#be5c4d')}
      ${line('M-6-48H106','#8e4b44',3)}
      ${repeat(5,i=>rect(6+i*19,-35,9,13,t===2?'#ffe58a':pine,1))}
      ${rect(25,-17,12,19,'#855247',2)}</g>`;
    const bush = (x,y,r) => `<g transform="translate(${x} ${y}) scale(${r})">
      ${oval(0,0,44,43,pine)}${oval(-11,-8,33,37,green)}${oval(9,-27,27,21,leaf)}
      ${repeat(10,()=>oval(rand(64)-35,rand(45)-31,4,3,rand(2)>1?'#ffd262':tile))}</g>`;
    const sunX = [421,720,817][t], sunY=[140,112,171][t];
    return `<svg viewBox="0 0 1200 430" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
      <defs>${grad('Sky',[hi,mid,lo,lo])}${grad('Grove',[sunlit,leaf,green])}${grad('Hill',[hill,leaf])}
      <radialGradient id="mktSun"><stop stop-color="#fffcaf"/><stop offset="1" stop-color="#fffeb1" stop-opacity="0"/></radialGradient></defs>
      ${rect(0,0,1200,430,fill('Sky'))}
      ${oval(sunX,sunY,154,154,fill('Sun'))}${oval(sunX,sunY,37,37,'#fffadd')}
      ${cloud(181,129,1.4)}${cloud(815,114,.94)}${cloud(468,157,.59)}${cloud(674,109,.46)}
      ${path('M0 112L88 147L135 100L215 163L340 119L406 172L435 169L522 211L688 156L759 202L915 124L970 168L1125 105L1200 155V430H0Z',far)}
      ${path('M266 146L340 119L391 160L346 139L350 151L328 136L302 146L314 136Z M838 162L916 124L970 168L916 142L921 151L900 140Z','#fff2cf9b')}
      ${path('M0 130Q212 112 491 253Q777 126 992 198Q1117 129 1200 123V430H0Z',fill('Hill'))}
      ${path('M0 181Q281 164 578 275Q767 199 1200 178V430H0Z',fill('Grove'))}
      ${repeat(14,i=>line(`M${109+70*i} ${209+rand(24)}l80 40`,'#ffe69666',6))}
      ${repeat(35,i=>tree(i*36,265-38*Math.cos(i*.36)+rand(8),.13+rand(.25)))}
      ${repeat(18,i=>house(i*70-20,292+rand(17)-30*Math.cos(i*.41),.52+rand(.49)))}
      ${repeat(18,i=>bush(i*70,317-21*Math.cos(i*.51),.66+rand(.51)))}
      ${path('M0 289Q250 351 532 329T1200 277V430H0Z','#ffcc8d')}
      ${path('M315 305Q723 325 465 430H0V282Z M816 312Q467 383 1056 430H1200V282Z',green)}
      ${[92,128,244,277,312,863,925,1012,1051,1135].map(x=>tree(x,325+rand(24),.88+rand(.83))).join('')}
      ${repeat(7,i=>bush(57*i,351+rand(38),1.45))}${repeat(7,i=>bush(885+57*i,364+rand(31),1.56))}
      ${[0,1].map(i=>`<g transform="translate(${i*1200} 0) scale(${i?-1:1} 1)">${line('M-60 34Q208 252 466 22','#85544a',2)}
      ${repeat(8,k=>{
        const x=k*44+31,y=142-(x-193)**2*.0017;
        return path('M-17 0H17L3 35Z',['#f44f48','#ffcc44','#258f86','#fff2c2'][k%4],`transform="translate(${x} ${y}) rotate(${(193-x)*.2})"`);
      })}</g>`).join('')}
      ${[0,1].map(i=>`<g transform="translate(${1200*i},0) scale(${i?-1:1} 1)">
        ${rect(0,246,224,184,'#844740')}${rect(0,345,254,85,'#e7884d')}${rect(0,355,254,6,'#ffbd64')}
        ${repeat(9,k=>oval(k*26+7,331+rand(5),17,15,['#ffaa2f','#ef602e','#8eb631'][i?2:k%2]))}
        ${repeat(8,k=>path(`M${k*32} 259l-5-48h26l11 48v8q-16 24-32 0Z`,k%2?'#fff3c8':i?'#e94640':'#27a698'))}
      </g>`).join('')}
      ${line('M520 95q7-2 12 6q3-9 11-11 M553 85q4-3 9 4q2-6 7-8 M781 144q6-1 9 6q3-8 10-8','#665369',2.4)}
      </svg>`;
  }
  // Species, fur highlight, fur shadow, shirt, shade, muzzle, ear kind, accessory.
  const cast = [
    ['tilki','#ffb742','#e05b21','#1ea987','#056065','#fff6cf','point','scarf'],
    ['ayı','#c87d4d','#87432d','#ffc944','#e47123','#ffdb9b','round','hat'],
    ['tavşan','#fff7dd','#e6b68e','#f88798','#a1365d','#fffbeb','long','flower'],
    ['kedi','#ffc65f','#d67145','#6cb8d5','#284982','#fff2c4','point','glasses'],
    ['rakun','#b5c9cc','#647287','#f75e50','#a82b42','#fbf1d8','round','scarf'],
    ['tavşan','#c2d4ea','#8596b8','#ffa534','#a94222','#fffaea','long','glasses'],
    ['ayı','#f9cb83','#b77939','#996ac9','#533389','#fff2cd','round','flower']
  ];
  const flower = (x,y,r) => `<g transform="translate(${x} ${y}) scale(${r})">
    ${repeat(7,i=>oval(0,-11,7,10,'#fffce9',`transform="rotate(${i*360/7})"`))}
    ${oval(0,0,8,8,'#f7a324')}${oval(-2,-2,5,4,'#ffe062')}</g>`;
  function actor(k) {
    const [animal,lit,dark,shirt,shadow,muzzle,ear,prop]=cast[k];
    const fox=animal==='tilki', cat=animal==='kedi', raccoon=animal==='rakun';
    const edge='stroke="#512f34" stroke-width="4" stroke-linejoin="round"';
    const symmetry=f=>[0,1].map(side=>`<g transform="translate(${side*280} 0) scale(${side?-1:1} 1)">${f(side)}</g>`).join('');
    const ears=symmetry(()=>`<g class="mkt-ear">${ear==='point'
      ?path('M48 130Q14 4 40 20Q87 37 105 78Z',fill('Fur'),edge)+path('M53 99Q26 16 44 34Q72 47 86 75Z',fox?'#5b3031':'#f18b7a')+path('M52 95L45 75L56 82L55 66L76 85Z','#ffe0b3')
      :ear==='long'
        ?path('M70 120Q-8 6 51 5Q88 5 106 99Z',fill('Fur'),edge)+path('M76 108Q20 17 53 19Q79 24 96 97Z','#efa29d')
        :oval(63,74,39,39,fill('Fur'),edge)+oval(62,75,25,25,'#613537')+oval(62,82,21,19,'#ec9281')
    }</g>`);
    const outline=fox?'M44 140C44 27 231 24 236 140L257 135L245 157L264 163Q222 222 142 232Q48 222 16 161L36 157L21 137Z'
      :'M40 143C36 26 237 20 240 143C277 226 203 232 140 232C71 232 1 218 40 143Z';
    return `<svg viewBox="0 0 280 304" aria-hidden="true" overflow="visible">
      <defs>${grad('Fur',[lit,dark],.17)}${grad('Coat',[shirt,shadow],.3)}
        ${grad('Eyes',['#2e2030','#59332f','#a95d39'])}${grad('Cream',['#fff9e3',muzzle],.2)}
        ${grad('Blush',['#ff9676','#e87072'])}${grad('Paw',[lit,lit,dark],.12)}
      </defs>
      ${path('M40 292Q43 206 111 192L165 195Q234 195 240 292Z',fill('Coat'),edge)}
      ${line('M47 282Q58 221 86 220',shirt,13)}
      ${path('M76 210Q120 245 146 266Q176 250 201 211Z',muzzle)}
      ${path('M71 225L88 204L142 261L195 201L207 228L143 277Z',shadow)}
      ${line('M84 223L141 269L201 221','#ffe8bc',3,'stroke-dasharray="3 6"')}
      ${oval(141,278,5,5,'#fff29f')}
      ${prop==='scarf'?path('M181 230Q202 256 205 292L174 291Q183 267 143 248Z','#ed4437',edge)+path('M60 201Q137 224 208 202Q235 231 196 242Q131 261 66 229Z','#f35838',edge)+line('M79 229Q151 252 194 235','#ffbc43',6):''}
      <g class="mkt-head">
      ${ears}
      ${path(outline,fill('Fur'),edge)}
      ${line('M52 121Q72 63 128 67', '#fff1aa7f',5)}
      ${raccoon?symmetry(()=>path('M45 157Q39 112 104 112Q146 114 133 159Q96 205 45 168Z','#424253')+line('M68 118Q94 97 116 116',muzzle,7)):''}
      ${fox?path('M24 161Q65 176 101 160Q150 189 184 162Q214 175 256 162Q211 220 141 229Q66 218 24 161',fill('Cream')):''}
      ${cat ? repeat(3,i=>path(`M${109+i*24} ${i===1?58:61}l9 ${i===1?35:27}l9 -26Z`,'#bd5d34'))+symmetry(()=>path('M41 137L62 144L40 150Z M37 154L63 161L36 167Z','#bd5d34')):''}
      ${!cat&&prop!=='hat'?path('M103 72Q111 56 132 50L130 60Q156 43 173 60Q156 57 158 68',lit):''}
      ${symmetry(()=>{
        const leftEye=cat?92:95;
        return `${oval(75,174,17,9,fill('Blush'),'opacity=".76"')}
        ${line('M69 173l-3 4m10-5-3 5m10-5-3 5','#ffccae',2.6)}
        ${!raccoon?line('M80 111Q91 104 104 109','#714135',5,'class="mkt-brow"'):''}
        <g class="mkt-open">
          ${oval(leftEye,145,20,23,'#fff6df')}
          ${oval(leftEye,145,16,20,fill('Eyes'))}
          ${oval(leftEye,143,13,15,'#231b29')}
          ${oval(leftEye-5,136,6,6,'#fff')}
          ${oval(leftEye+5,152,2.9,2.9,'#fff9e2')}
          ${line('M75 136Q86 110 110 128',ink,4)}
        </g>
        ${line('M77 149Q94 126 112 149',ink,7,'class="mkt-closed"')}`;
      })}
      ${!fox?oval(140,185,45,34,muzzle):oval(140,175,39,23,muzzle)}
      ${cat?symmetry(()=>line('M89 188L21 185M86 195L31 205','#613539',2.8)):''}
      ${line('M140 174V182M121 183Q130 194 140 182Q149 194 159 182',ink,4,'class="mkt-smile"')}
      <g class="mkt-talk">
        ${path('M122 182Q140 188 158 182Q159 207 140 208Q123 207 122 182',ink)}
        ${path('M128 200Q141 188 153 200Q141 212 128 200','#ff8089')}
      </g>
      ${line('M127 194Q140 182 153 194',ink,4,'class="mkt-oops"')}
      ${path('M126 166C127 159 152 159 154 166Q154 174 140 178Q126 174 126 166',cat?'#a0474b':ink)}
      ${oval(135,165,4,2,'#fffbebb3')}
      ${prop==='glasses'?symmetry(()=>oval(94,145,31,31,'#fff5d320','stroke="#413552" stroke-width="6"')+line('M63 144L43 134','#413552',6))+line('M125 143Q140 135 155 143','#413552',6):''}
      ${prop==='flower'?flower(208,83,1.3)+flower(181,67,.7):''}
      ${prop==='hat'?oval(137,49,58,38,fill('Coat'),edge)+oval(137,13,11,11,shirt,edge)+path('M66 74Q73 43 138 42Q203 42 211 74L210 84Q140 66 69 84Z','#ffc63c',edge)+line('M85 59l-4 16M99 55l-2 18M114 50l-1 20M129 48v20M145 48v20M162 49l2 20M179 53l2 19M193 60l3 14','#da7b29',4):''}
      </g>
      ${symmetry(()=>oval(71,290,42,10,'#5f203850')+path('M34 274C31 233 94 226 104 264Q112 288 94 284Q78 298 60 288Q34 292 34 274',fill('Paw'),edge)+line('M59 287Q52 281 57 270M94 283Q85 281 90 267','#68392f',3)+line('M44 263Q54 242 71 248','#fff0b56d',4))}
    </svg>`;
  }

  function decor(right) {
    // Hanging garlic and pepper ropes on the stall posts.
    return `<svg viewBox="0 0 86 300" class="mkt-rope" style="${right?'right':'left'}:2%" aria-hidden="true">
      ${line('M40 0Q54 125 33 213','#62302a',5)}
      ${repeat(7,i=>`<g transform="translate(${44-i*1.6},${52+i*24}) rotate(${(i%2?1:-1)*(i===6?7:43)})">
        ${right ? path('M-6 0L-8 23Q-36 31-17 53Q-10 60 0 55Q21 62 21 38Q22 30 6 22L6 0Z','#ffefc0')+
          line('M-5 5Q-2 22-9 30Q-19 43-3 55M3 11Q1 22 10 34Q17 44 7 54','#eebb86',3):
          path('M-4 9C-36 22 7 75 16 76Q4 49 13 32Q24 13 3 9Z','#b72327')+path('M-4 9C-36 22 7 75 16 76Q-2 56 4 32Q13 11 3 9Z','#ef4431')+
          line('M-10 21Q-14 29-6 39','#ff9955',4)+path('M-2-4L-1 8Q-13 8-15 19L-8 17L-3 20L5 17L13 21L8 9L3 6L4-7Z','#487240')}
      </g>`)}</svg>`;
  }
  const awning = `<svg xmlns="http://www.w3.org/2000/svg" width="144" height="60" viewBox="0 0 144 60">
    ${grad('Red',['#da4936','#ef6241','#c9382c','#ae2724'])}${grad('White',['#f5d092','#fff4ce','#ffe9b1','#efb873'])}
    ${repeat(2,i=>`<g transform="translate(${i*72} 0)">${path('M0 0H72V39Q66 60 36 60Q6 60 0 39Z',fill(i?'White':'Red'))}
      ${line('M2 37Q9 55 36 55Q62 55 70 37',i?'#fff8da':'#ff9966',2)}
      ${line('M2 26H70','#6726202b',3)}${line('M2 29H70','#ffffb74d',2)}</g>`)}
  </svg>`;
  const styles = `
  .mkt{direction:ltr;position:absolute;inset:0;overflow:hidden;isolation:isolate;background:#663327;color:#512b27;font-family:Nunito,"Trebuchet MS","Segoe UI",sans-serif;user-select:none;-webkit-user-select:none;text-align:center;line-height:1.15;-webkit-tap-highlight-color:transparent}
  .mkt *{box-sizing:border-box}
  .mkt svg{display:block;flex:none}
  .mkt button{all:unset;box-sizing:border-box;cursor:pointer;display:flex;align-items:center;justify-content:center;font:inherit;text-align:center;color:inherit;touch-action:manipulation}
  .mkt button:focus-visible{outline:3px solid white;box-shadow:0 0 0 6px #086e81;z-index:4}
  .mkt img{display:block;pointer-events:none;-webkit-user-drag:none}
  .mkt-scene,.mkt-desk,.mkt-view,.mkt-canopy,.mkt-stage,.mkt-glow,.mkt-rope,.mkt-stamp{position:absolute}
  .mkt-scene{top:0;left:0;background:#b5eadc}
  .mkt-view,.mkt-glow,.mkt-view>svg{inset:0;width:100%;height:100%}
  .mkt-glow{background:radial-gradient(ellipse at 49% 57%,transparent 43%,#36203f29 85%),linear-gradient(#74403e4d,transparent 30%)}
  .mkt-rope{top:0;width:12%;max-width:calc(var(--ah)*.34);filter:drop-shadow(3px 5px 0 #6625173d)}
  .mkt-narrow .mkt-rope{display:none}
  .mkt-canopy{left:0;top:0;right:0;height:var(--ah-top);background:center top/auto 100% repeat-x url("data:image/svg+xml,${encodeURIComponent(awning)}");filter:drop-shadow(0 5px 1px #62221e52)}
  .mkt-stage{display:flex;align-items:center;justify-content:center;bottom:0;left:0;right:0;height:calc(100% - var(--ah-top)*.89);pointer-events:none}
  .mkt-actor{width:var(--aw);align-self:flex-end;position:relative;bottom:calc(-.084 * var(--aw));z-index:2;transform-origin:50% 100%}
  .mkt-actor>svg{width:100%;height:auto}
  .mkt-actor.mkt-coming{animation:mkt-enter .48s cubic-bezier(.2,.7,.3,1) backwards}
  .mkt-actor.mkt-leaving{animation:mkt-leave .4s ease-in both}
  .mkt-bubble{position:relative;pointer-events:auto;display:flex;flex-direction:column;justify-content:space-evenly;align-items:center;width:var(--bw);height:var(--bh);z-index:3;font-size:var(--fs);font-weight:800;background:linear-gradient(170deg,#fff,#fffae9);box-shadow:0 4px #ffd9a3,0 6px 0 2px #6432264a,0 12px 22px #5629163b;border-radius:1.42em;padding:.2em .46em;margin-left:.22em;transition:opacity .2s,transform .3s}
  .mkt-bubble:before{content:"";position:absolute;width:1.55em;height:1.5em;background:#fffdf5;clip-path:polygon(0 100%,100% 0,100% 85%);right:99%;top:46%;filter:drop-shadow(1px 3px 0 #efbf8a)}
  .mkt-bubble.mkt-hide{opacity:0;transform:scale(.85)}
  .mkt-tools{display:flex;width:100%;align-items:center;justify-content:space-between;gap:.15em}
  .mkt-tools .mkt-prompt,.mkt-tools .mkt-tip{flex:none;aspect-ratio:1;width:clamp(40px,2.7em,68px);border-radius:50%;background:#ffe6a8;color:#784114;box-shadow:0 3px #e9aa4f,inset 0 2px #fff2cd}
  .mkt-tools .mkt-prompt{background:#dbf5f2;color:#075951;box-shadow:0 3px #63b1aa,inset 0 2px #effff8}
  .mkt-tools .mkt-prompt svg,.mkt-tools .mkt-tip svg{width:1.42em;height:1.42em}
  .mkt-tools .mkt-prompt:active,.mkt-tools .mkt-tip:active{transform:translateY(2px)}
  .mkt-tools .mkt-tip.mkt-lit{background:#ffca41;box-shadow:0 0 0 3px #f4a02e,inset 0 2px #ffdd72}
  .mkt-note{flex:1;display:flex;align-items:center;justify-content:center;min-width:0;white-space:nowrap;font-weight:1000;letter-spacing:-.03em;color:#09655b;height:2.2em}
  .mkt-note .mkt-word{display:block}
  .mkt-note svg{width:1.65em;height:1.65em;color:#ba4b30}
  .mkt-note .mkt-bars{max-width:3.35em;height:2.44em}
  .mkt-steps{display:flex;width:100%;gap:.29em;align-items:center;justify-content:center;max-height:50%;margin-bottom:.38em}
  .mkt-steps .mkt-step{display:flex;position:relative;flex:1;max-width:min(4.3em,var(--step));aspect-ratio:1;border:2px dashed #d79952;background:#fff5e2;border-radius:.82em;color:#986238;font-weight:900;line-height:1;transition:background .14s,box-shadow .16s}
  .mkt-step b{font-size:1.31em}
  .mkt-step:only-child b{font-size:2em}
  .mkt-step.mkt-current{color:#fff;background:#0c8379;box-shadow:0 3px 0 #065751,inset 0 2px 0 #39ac94;border:0}
  .mkt-step.mkt-current:after{content:"";position:absolute;top:calc(100% + .32em);width:.86em;height:.48em;background:#008275;clip-path:polygon(50% 0,100% 100%,0% 100%);animation:mkt-ready .68s ease-in-out alternate infinite}
  .mkt-step.mkt-saying{outline:3px solid #efa12d;outline-offset:1px}
  .mkt-step.mkt-wait{background:#fff3cd;animation:mkt-next .6s ease-in-out alternate infinite}
  .mkt-step.mkt-done{background:#ebffd8;border:2px solid #60914c;box-shadow:0 2px 0 #476b3c}
  .mkt-step>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:.65em}
  .mkt-step>svg{position:absolute;right:-.22em;bottom:-.13em;width:1.3em;height:1.3em;padding:.15em;color:#fff;background:#218543;border-radius:50%}
  .mkt-bars{display:flex;gap:.18em;align-items:center;justify-content:center;height:100%;width:100%}
  .mkt-bars i{height:34%;width:7%;border-radius:1em;background:currentColor}
  .mkt-bars i:nth-child(2),.mkt-bars i:nth-child(4){height:63%;animation-delay:-.12s}
  .mkt-bars i:nth-child(3){height:45%;animation-delay:-.24s}
  .mkt-bars i:nth-child(5){height:31%;animation-delay:-.31s}
  .mkt-saying .mkt-bars i{animation-name:mkt-sound;animation-duration:.39s;animation-timing-function:ease-in-out;animation-direction:alternate;animation-iteration-count:infinite}
  .mkt-desk{display:flex;flex-direction:column;bottom:0;right:0;background-color:#46766b;background-image:linear-gradient(90deg,#1c514963 50%,transparent 50%),linear-gradient(#1a59505c 50%,transparent 50%);background-size:38px 38px;box-shadow:inset 0 0 55px #10271c80}
  .mkt-rim{position:relative;height:var(--rh);flex:none;border-top:3px solid #ffc472;border-bottom:3px solid #7b3a25;background:linear-gradient(#e39750 1%,#bf672e 15%,#be652e 19%,#92401e 21%,#b65826 25%,#bd6229 82%,#92431d);box-shadow:0 6px 0 #5f2820,0 10px 12px #2f222c56,inset 0 1px 1px #ffcd86;display:flex;align-items:center;justify-content:center;font-size:calc(var(--rh)*.43);z-index:1}
  .mkt-rim:before,.mkt-rim:after{content:"";position:absolute;width:.56em;height:.56em;left:3%;top:45%;border-radius:50%;background:radial-gradient(at 40% 30%,#fbefba 8%,#dfa745 19%,#a05620 65%);box-shadow:0 2px 0 #693524}
  .mkt-rim:after{left:auto;right:3%}
  .mkt-customer{display:flex;align-items:center;justify-content:center;gap:.39em;font-weight:900;padding:.21em .72em;color:#fff5cf;border-radius:2em;background:#80381e;box-shadow:0 1px 1px #fead65,inset 1px 2px 3px #522216;margin-top:.2em;min-height:1.48em}
  .mkt-customer svg{width:1.14em;height:1.14em;color:#ffdb83}
  .mkt-customer b{min-width:2.1em;font-size:.91em}
  .mkt-stars{display:flex;gap:.17em;margin-left:.2em}
  .mkt-stars svg{color:#562822;filter:drop-shadow(0 1px #a74e23)}
  .mkt-stars .mkt-filled svg{color:#ffcb44;filter:drop-shadow(0 2px #c06c2d)}
  .mkt-stars .mkt-helped svg{color:#ffe7c0}
  .mkt-prize{position:absolute;pointer-events:none;top:86%;left:50%;transform:translateX(-50%);display:flex;align-items:center;padding:.3em .63em .24em;gap:.25em;line-height:1;color:#ffefb6;background:#70341c;box-shadow:0 .13em #ba6525;border-radius:.9em;border:2px solid #ffe086;z-index:2;font-size:1.05em;font-weight:1000}
  .mkt-prize svg{width:1.07em;height:1.07em;color:#ffd54b}
  .mkt-surface{flex:1;display:flex;justify-content:center;align-items:center;padding-top:5px;min-height:0}
  .mkt-crate{display:grid;position:relative;gap:var(--gap);padding:var(--gap);grid-template-columns:repeat(var(--cols),var(--cw));grid-auto-rows:var(--ch);background:linear-gradient(115deg,#703a25,#a9562c 26%,#7f3923 74%,#572722);border:4px solid #e69a4e;border-radius:calc(var(--gap)*1.3);box-shadow:0 -3px #fab970,0 4px #a25225,0 7px #693825,0 12px 24px #152c2ab0,inset 0 0 10px #35100780}
  .mkt-crate .mkt-card{cursor:grab;touch-action:none;position:relative;display:flex;flex-direction:column;gap:.1em;padding:var(--pad);font-size:var(--label);border-radius:.8em;background:linear-gradient(145deg,#fff7e3 15%,#ffefd2);box-shadow:0 3px #e7b36c,0 5px 5px #311209af;transition:transform .14s,box-shadow .14s;flex-shrink:0}
  .mkt-card .mkt-photo{display:block;position:relative;width:100%;min-height:0;flex:1;border-radius:.56em;overflow:hidden;background:#fff}
  .mkt-photo img{width:100%;height:100%;position:absolute;inset:0;object-fit:cover}
  .mkt-photo:after{position:absolute;content:"";inset:0;border-radius:inherit;box-shadow:inset 1px 1px 4px #7b351c63}
  .mkt-card .mkt-key{position:absolute;font-size:.82em;z-index:1;left:.56em;top:.56em;border-radius:50%;height:1.63em;width:1.63em;display:flex;align-items:center;justify-content:center;color:#fff;background:#64352bdb;box-shadow:0 2px 0 #401a1280;font-weight:900}
  .mkt-card .mkt-label{display:none}
  .mkt-card.mkt-packed .mkt-photo{opacity:.53}
  .mkt-card.mkt-packed .mkt-key{display:flex;background:#05786a;color:#fff;width:2.2em;height:2.2em}
  .mkt-card.mkt-packed .mkt-key svg{width:1.7em;height:1.7em}
  .mkt-crate .mkt-card.mkt-packed{cursor:default}
  @media(pointer:coarse){.mkt-card:not(.mkt-packed) .mkt-key{display:none}}
  .mkt-card.mkt-wrong{box-shadow:0 0 0 4px #ff7046;background:#ffd4bb;animation:mkt-shake .32s ease-in-out}
  .mkt-card.mkt-good{background:#c1ffc3;box-shadow:0 0 0 4px #55c581}
  .mkt-card.mkt-focus{background:#ffeb7b;box-shadow:0 0 0 4px #ffbd2d,0 0 12px 7px #ffc800b0;z-index:1}
  .mkt-card.mkt-grabbed{opacity:.48}
  .mkt-card:active{transform:scale(.97)}
  .mkt-grabbing .mkt-bubble{outline:4px solid #ffc039}
  .mkt-grabbing .mkt-bubble.mkt-over{outline-color:#64e09a}
  .mkt-fly{position:absolute;pointer-events:none;z-index:12;border:4px solid #fff3d7;border-radius:20%;box-shadow:0 4px 8px #3e1a2090;object-fit:cover;transform:translate(-50%,-50%)}
  .mkt-spark{position:absolute;z-index:6;pointer-events:none;color:#ffce38;width:1.3em;filter:drop-shadow(0 2px #ac472c86)}
  .mkt-spark svg{width:100%;height:auto}
  .mkt-heart{position:absolute;width:22%;left:75%;top:25%;color:#ff493f;transform-origin:center;filter:drop-shadow(0 3px #ba2531)}
  .mkt-heart svg{width:100%;height:auto}
  .mkt-notice{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}
  @media(hover:hover){
    .mkt .mkt-card:hover{transform:translateY(-3px);outline:3px solid #ffce56}
    .mkt .mkt-tip:hover,.mkt .mkt-prompt:hover{background:#ffe5ad}
    .mkt .mkt-step:hover{outline:2px solid #e2aa5e}
  }
  .mkt-head{transform-origin:140px 226px;transition:transform .3s ease-out}
  .mkt-ear{transform-origin:77px 100px}
  .mkt-actor .mkt-closed,.mkt-actor .mkt-oops,.mkt-actor .mkt-talk{display:none}
  .mkt-actor.mkt-speaking .mkt-talk,.mkt-actor.mkt-joy .mkt-talk,.mkt-actor.mkt-joy .mkt-closed,.mkt-actor.mkt-no .mkt-oops{display:block}
  .mkt-actor.mkt-speaking .mkt-smile,.mkt-actor.mkt-joy .mkt-smile,.mkt-actor.mkt-joy .mkt-open,.mkt-actor.mkt-no .mkt-smile{display:none}
  .mkt-open{transform-origin:center 145px;animation:mkt-blink 4.3s infinite}
  .mkt-speaking .mkt-talk{transform-origin:center 184px;animation:mkt-yap .19s ease-in-out alternate infinite}
  .mkt-speaking .mkt-head{transform:rotate(-4deg) translateY(-3px)}
  .mkt-speaking .mkt-ear{animation:mkt-ears .42s .1s ease-in-out}
  .mkt-joy .mkt-head{animation:mkt-nod .62s ease-out}
  .mkt-joy .mkt-ear{animation:mkt-ears .46s .13s ease-in-out}
  .mkt-no .mkt-head{transform:rotate(8deg) translateY(4px)}
  .mkt-no .mkt-brow{transform:translateY(9px)}
  .mkt-freeze *, .mkt-still *{animation-play-state:paused!important}
  .mkt-still *{animation:none!important;transition:none!important}
  @keyframes mkt-blink{0%,56%,59%,100%{transform:scaleY(1)}57.5%{transform:scaleY(.09)}}
  @keyframes mkt-yap{from{transform:scaleY(.45)}to{transform:scaleY(1)}}
  @keyframes mkt-ready{from{transform:translateY(0)}to{transform:translateY(.18em)}}
  @keyframes mkt-next{from{opacity:.55}to{opacity:1}}
  @keyframes mkt-enter{0%{transform:translate(-42%,60%) rotate(-12deg);opacity:0}58%{transform:translate(1%,-4%) rotate(2deg)}83%{transform:translate(0,1%)}100%{transform:none}}
  @keyframes mkt-leave{0%{transform:none}18%{transform:translate(-3%,-3%)}100%{transform:translate(57%,84%) rotate(9deg);opacity:0}}
  @keyframes mkt-ears{0%,100%{transform:none}40%{transform:rotate(-10deg)}75%{transform:rotate(2deg)}}
  @keyframes mkt-sound{from{transform:scaleY(.41)}to{transform:scaleY(1.12)}}
  @keyframes mkt-nod{0%,100%{transform:none}22%{transform:translateY(8px) rotate(3deg)}54%{transform:translateY(-15px) rotate(-6deg)}82%{transform:translateY(2px)}}
  @keyframes mkt-shake{0%,100%{transform:none}25%,69%{transform:translateX(-4px)}44%,85%{transform:translateX(4px)}}
  `;

  window.LLListeningGames = window.LLListeningGames || {};
  window.LLListeningGames.market = function market(g) {
    const {root, signal} = g;
    const format = (template, ...args) => template.replace(/%(\d+)\$[ds]/g, (_, n) => String(args[n - 1]));
    const cards = g.cards.filter(card => card.image && card.audio);
    if (cards.length < 4) throw new Error(g.text.marketMissing);
    const plan = [null,[1,1,1,1,2,2],[1,1,2,2,2,3,3],[2,2,2,3,3,4,4]][g.level];
    const stockSize = Math.min(cards.length,[0,4,6,9][g.level]);
    const deck = cards.slice(0,[0,6,10,14][g.level]);
    const guests = g.shuffle([0,1,2,3,4,5,6]);
    const visits = new Map();
    const retry = new Map();
    const activeEffects = new Set();
    const sum = plan.reduce((n,v)=>n+v,0);
    const options = {signal};
    let done = false, sale = -1, cart = [], stock = [], progress = 0, customer = -1;
    let index = 0, spoken = -1, request = 0, errors = 0, hinted = false;
    // index is the next item to pack. heard counts words that have started.
    // Spoken progress never rolls back, even when the learner replays a slot.
    let heard = 0, playing = false, repeatAfter = -1, leaving = false;
    let lastWrong = -1, lastWrongAt = -Infinity;
    let stepButtons = [], goods = [], drag = null, noClick = -1, clean = true;
    let clearNote = null, timeOfDay = -1;
    const bars='<span class="mkt-bars" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span>';
    const $ = cls => root.querySelector('.mkt-'+cls);
    root.innerHTML = `
      <style>${styles}</style>
      <div class="mkt${g.reduced?' mkt-still':''}">
        <div class="mkt-scene">
          <div class="mkt-view"></div><div class="mkt-glow"></div>
          ${decor(false)}${decor(true)}
          <div class="mkt-canopy"></div>
          <div class="mkt-stage">
            <div class="mkt-actor" aria-hidden="true"></div>
            <div class="mkt-bubble">
              <div class="mkt-tools">
                <button type="button" class="mkt-prompt" aria-keyshortcuts="R">${symbol('hear')}</button>
                <div class="mkt-note" aria-hidden="true"></div>
                <button type="button" class="mkt-tip" aria-keyshortcuts="H">${symbol('bulb')}</button>
              </div>
              <div class="mkt-steps" role="group"></div>
            </div>
          </div>
        </div>
        <div class="mkt-desk">
          <div class="mkt-rim"><div class="mkt-customer">${symbol('bag')}<b></b>
            <div class="mkt-stars" role="img">${repeat(plan.length,()=>'<i>'+symbol('star')+'</i>')}</div>
          </div></div>
          <div class="mkt-surface"><div class="mkt-crate" role="group"></div></div>
        </div>
        <div class="mkt-notice" role="status" aria-live="polite"></div>
      </div>`;
    const game = root.querySelector('.mkt'), stage = $('scene'), scene = $('view');
    const desk = $('desk'), stand = $('crate'), bubble = $('bubble'), buyer = $('actor');
    const steps = $('steps'), prompt = $('prompt');
    const tip = $('tip'), note = $('note'), status = $('notice'), stars=$('stars');
    // Use DOM setters for all translated labels and lesson data.
    prompt.setAttribute('aria-label', g.text.marketReplay);
    tip.setAttribute('aria-label', g.text.marketHint);
    steps.setAttribute('aria-label', g.text.marketOrder);
    stand.setAttribute('aria-label', g.text.marketCounter);
    const ann = str => status.textContent = str;
    const spokenLabel = card => [card.z, card.tr].filter(Boolean).join(' · ');

    function fit(el, max, px) {
      el.style.fontSize=px+'px';
      if (el.scrollWidth>max) el.style.fontSize = Math.max(9,px*max/el.scrollWidth-.4)+'px';
    }
    function fitTip() {
      const label=note.querySelector('.mkt-word');
      if(label)fit(label,note.clientWidth-1,parseFloat(getComputedStyle(note).fontSize)*1.12);
    }
    function resize() {
      const W=game.clientWidth, H=game.clientHeight;
      if(!W || !H) return;
      const split = W/H>1.96 || (H<447 && W>=614);
      const width = split ? Math.round(W*.475) : W;
      const high = split ? H : Math.round(H*(H>W*1.15?.39:.445));
      const aw = Math.round(Math.min(width*.43,high*.8,380));
      const bw = Math.round(Math.min(width*.53,Math.max(196, high*.93),420));
      const bh = Math.round(Math.min(high*.71,bw*.85));
      const top = Math.min(high*.18,width*.113,72);
      const fs = Math.min(25,Math.max(12.4,Math.min(bw*.087,bh*.107)));
      const rim=Math.max(30,Math.min(54,Math.min(H*.072,width*.11)));
      const areaWidth=split?W-width:W;
      const areaHeight=(split?H:H-high)-rim;
      Object.assign(stage.style,{width:width+'px',height:high+'px'});
      Object.assign(desk.style,{width:areaWidth+'px',height:(areaHeight+rim)+'px'});
      game.classList.toggle('mkt-narrow',width<aw+bw+130);
      const gap = Math.floor(Math.max(5,Math.min(16,Math.min(areaWidth,areaHeight)*.034)));
      const usableH=areaHeight-32, usableW=areaWidth-21;
      const layouts = stockSize===4?[2,4]:stockSize===6?[3,2,6]:
        stockSize===8?[4,3,2,8]:stockSize===9?[3,5,9]:[3,4];
      const size = n => {
        const rows=Math.ceil(stockSize/n);
        // Keep six items in two rows unless a taller layout buys larger targets.
        const scale=stockSize===6 && n===2 ? .925 : 1;
        return scale*Math.min((usableW-gap*(n+1))/n,(usableH-gap*(rows+1))/rows);
      };
      const cols=layouts.reduce((best,n)=>size(n)>size(best)?n:best);
      const rows = Math.ceil(stockSize/cols);
      const ch = Math.floor(Math.min(248,(usableH-(rows+1)*gap)/rows,(usableW-(cols+1)*gap)/cols));
      const cw = ch;
      const font = Math.max(11,Math.min(21,cw*.136));
      const pad = Math.round(Math.max(3, Math.min(8, ch*.039)));
      const props={ah:high, aw, bw, bh, 'ah-top':top, fs, step:bh*.45, rh:rim, gap, cw, ch, label:font, pad};
      Object.entries(props).forEach(([k,v])=>game.style.setProperty('--'+k,v+'px'));
      game.style.setProperty('--cols',cols);
      const empty=cols*rows-stockSize;
      goods.forEach((b,i)=>{
        b.style.left=i>=cols*(rows-1)?empty*(cw+gap)/2+'px':'';
      });
      fitTip();
    }

    function effect(el,frames,ms,rm=false) {
      if (g.reduced || !el.animate) {if(rm) el.remove();return;}
      const fx=el.animate(frames,{duration:ms,easing:'ease-out',fill:'none'});
      activeEffects.add(fx);
      fx.onfinish=fx.oncancel=()=>{activeEffects.delete(fx);if(rm)el.remove();};
    }
    function center(el) {
      const r=el.getBoundingClientRect(), bounds=game.getBoundingClientRect();
      return [r.left-bounds.left+r.width/2, r.top-bounds.top+r.height/2, r.width];
    }
    function fly(card,x,y,width) {
      const el=new Image();
      el.className='mkt-fly';
      el.alt=''; el.src=card.image;
      Object.assign(el.style,{left:x+'px',top:y+'px',width:width+'px',height:width+'px'});
      game.append(el);
      return el;
    }
    function pack(card,el,slot) {
      if (g.reduced) return;
      const [x,y,w]=center(el), [tx,ty,tw]=center(slot);
      if(Math.hypot(tx-x,ty-y)<tw) return;
      effect(fly(card,x,y,w),[
        {left:x+'px',top:y+'px',transform:'translate(-50%,-50%) rotate(-4deg)'},
        {offset:.52,left:((x+tx)*.5-24)+'px',top:((y+ty)*.5-32)+'px',transform:'translate(-50%,-50%) scale(.8) rotate(12deg)'},
        {left:tx+'px',top:ty+'px',transform:`translate(-50%,-50%) scale(${tw/w})`}
      ],345,true);
    }
    function celebrate() {
      if(g.reduced) return;
      const [x,y,w]=center(buyer);
      for(let i=0;i<12;i++){
        const el=document.createElement('span'), a=i*Math.PI/6;
        el.className='mkt-spark';
        el.innerHTML=symbol(i%2?'heart':'star');
        Object.assign(el.style,{left:x+'px',top:y+'px',color:i%3?'#ffcd32':'#fffbd1',width:w*.1+'px'});
        game.append(el);
        effect(el,[{transform:`translate(${w*.36*Math.cos(a)}px,${w*.32*Math.sin(a)}px) scale(0)`,opacity:0},
          {offset:.4,opacity:1},
          {transform:`translate(${w*.68*Math.cos(a)}px,${w*(.63*Math.sin(a)-.15)}px) rotate(47deg) scale(1)`,opacity:0}],755,true);
      }
      const el=document.createElement('span');
      el.className='mkt-heart';el.innerHTML=symbol('heart');buyer.append(el);
      effect(el,[{transform:'scale(0)'},{offset:.28,transform:'translateY(-50%) scale(1.18)'},{offset:.68,opacity:1},{transform:'translateY(-122%) scale(.88)',opacity:0}],980,true);
    }
    // Keep the stall stable for pairs of visitors. Bring missed names back
    // after another order and balance the other slots across the lesson.
    function nextOrder() {
      const due = deck.filter(c=>retry.has(c) && retry.get(c)<=sale);
      const balance = list => g.shuffle(list).sort((a,b)=>(visits.get(a)||0)-(visits.get(b)||0));
      const n = plan[sale];
      if(sale%2===0 || due.some(c=>!stock.includes(c))) {
        const old = stock;
        stock=g.shuffle([...due,...balance(deck.filter(c=>!due.includes(c)))].slice(0, stockSize));
        if (old.length && stock.every((c,i)=>old[i]===c)) stock.push(stock.shift());
        displayStock();
      }
      const choices=balance(stock.filter(c=>!due.includes(c)));
      cart=[...due.filter(c=>stock.includes(c)),...choices.filter(c=>!cart.includes(c)),...choices.filter(c=>cart.includes(c))].slice(0,n);
      cart=g.shuffle(cart);
      cart.forEach(card=>{
        retry.delete(card);
        visits.set(card,(visits.get(card)||0)+1);
      });
    }
    function displayStock() {
      const focused=goods.findIndex(el=>el.matches(':focus-visible'));
      stand.innerHTML=repeat(stock.length,i=>`<button type="button" data-goods="${i}" class="mkt-card">
          <span class="mkt-photo"><img alt="" draggable="false"></span>
          <span class="mkt-key" aria-hidden="true">${i+1}</span><span class="mkt-label" dir="auto"></span>
        </button>`);
      goods=Array.from(stand.children);
      goods.forEach((el,i)=>{
        const image=el.querySelector('img');
        image.src=stock[i].image;
        el.querySelector('.mkt-label').textContent=stock[i].tr;
        el.setAttribute('aria-keyshortcuts',String(i+1));
        el.setAttribute('aria-label',(i+1)+'. '+stock[i].tr);
      });
      if(focused>=0) goods[focused].focus({preventScroll:true});
      resize();
      if(sale>0) effect(stand,[{transform:'translateY(11px)',opacity:.45},{transform:'none',opacity:1}],260);
    }
    function drawSteps() {
      note.classList.toggle('mkt-saying',spoken>=0);
      tip.classList.toggle('mkt-lit',hinted);
      tip.setAttribute('aria-disabled',String(leaving));
      stepButtons.forEach((el,i)=>{
        el.classList.toggle('mkt-current',i===index&&i<heard);
        el.classList.toggle('mkt-wait',i===index&&i>=heard);
        el.classList.toggle('mkt-saying',i===spoken);
        el.classList.toggle('mkt-done',i<index);
        if(i<index&&!el.querySelector('img')){
          const img=new Image();img.alt='';img.src=cart[i].image;
          el.innerHTML=symbol('tick');el.prepend(img);
          el.setAttribute('aria-label', format(g.text.marketPacked, i + 1, cart[i].tr));
        } else if(i>=index){
          el.innerHTML='<b>'+(cart.length===1?'?':(i+1))+'</b>';
        }
      });
    }
    function show(card=null,miss=false) {
      if(miss){note.innerHTML=symbol('cross');return;}
      if(!card){note.innerHTML=bars;return;}
      note.innerHTML='<span class="mkt-word" dir="auto"></span>';
      note.firstChild.textContent=card.z||card.tr;
      fitTip();
    }
    function resetNote(){
      clearNote=null;
      show(hinted ? cart[index] : null);
    }
    function reveal(auto=false) {
      if(g.paused || done || leaving || index>=cart.length)return;
      clearNote?.();
      const c=cart[index];
      if(!hinted){
        if(!auto)g.fx('tap');
        hinted=true;clean=false;
        if(goods.includes(document.activeElement))tip.focus({preventScroll:true});
        goods[stock.indexOf(c)].classList.add('mkt-focus');
        retry.set(c,Math.min(plan.length-1,sale+2));
      }
      drawSteps();show(c);ann(spokenLabel(c));
      if(!auto)repeatCurrent();
    }
    // Keep the active order intact after a miss or hint. Repeat a word only
    // if the learner still needs it when the initial queue has finished.
    function repeatCurrent(){
      if(index>=heard||spoken===index)return;
      if(playing)repeatAfter=index;
      else listen(index);
    }
    function listen(single=null) {
      if(g.paused||done||leaving||!cart.length)return;
      if(single!==null&&single>=heard&&playing){
        effect(stepButtons[heard],[{transform:'scale(.86)'},{transform:'none'}],220);
        return;
      }
      const token=++request;
      const pending=cart.map((_,i)=>i);
      // An individual replay may interrupt a list. Resume from the interrupted
      // word if necessary, then deliver every remaining prompt in order.
      let queue=pending;
      if(single!==null){
        const slot=Math.min(single,heard);
        const resume=spoken>=0&&spoken===heard-1?spoken:heard;
        queue=[slot,...pending.slice(resume).filter(i=>i!==slot)];
      }
      playing=true;repeatAfter=-1;
      steps.setAttribute('aria-busy','true');
      async function play() {
        if(token!==request||done||leaving)return;
        const i=queue.shift();
        // Mark this position before audio playback. Input never waits for
        // "ended", the rest of the order, or a prior answer's animation.
        heard=Math.max(heard,i+1);spoken=i;
        buyer.classList.add('mkt-speaking');
        drawSteps();
        let ok;
        try{ok=await g.say(cart[i]);}catch{ok=false;}
        if(token!==request||done||leaving)return;
        buyer.classList.remove('mkt-speaking');
        spoken=-1;drawSteps();
        if(ok===false && !g.paused && index===i&&!hinted)reveal(true);
        if(queue.length){g.later(play,230);return;}
        playing=false;
        steps.setAttribute('aria-busy','false');
        if(repeatAfter===index&&i!==index) {
          const target=index;
          g.later(()=>{if(request===token&&target===index)listen(target);},230);
        }
      }
      play();
    }
    function enter() {
      if(done)return;
      if(++sale===plan.length){done=true; g.finish(); return;}
      clearNote?.();resetDrag();
      clean=true; hinted=leaving=playing=false; index=errors=heard=0; spoken=repeatAfter=lastWrong=-1;
      customer=guests[sale];
      const t=Math.min(2,Math.floor(sale*3/plan.length));
      if(t!==timeOfDay) {timeOfDay=t; scene.innerHTML=village(t);}
      nextOrder();
      goods.forEach((el,i)=>{
        el.classList.remove('mkt-packed','mkt-good','mkt-wrong','mkt-focus');
        el.removeAttribute('aria-disabled');
        el.querySelector('.mkt-key').textContent=i+1;
      });
      buyer.className='mkt-actor mkt-coming';
      buyer.innerHTML=actor(customer);
      bubble.classList.remove('mkt-hide');
      $('customer').querySelector('b').textContent=(sale+1)+' / '+plan.length;
      stars.setAttribute('aria-label', format(g.text.marketCustomer, sale + 1));
      steps.innerHTML=repeat(cart.length,i=>`<button type="button" class="mkt-step" data-step="${i}"></button>`);
      stepButtons=Array.from(steps.children);
      stepButtons.forEach((button, i) => button.setAttribute('aria-label', format(g.text.marketListenItem, i + 1)));
      show(); drawSteps();
      ann(format(cart.length === 1 ? g.text.marketOneItem : g.text.marketManyItems, sale + 1, cart.length));
      g.replay(()=>listen());
      listen();
    }
    function complete() {
      if(leaving) return;
      leaving=true;playing=false; ++request; spoken=-1;
      steps.setAttribute('aria-busy','false');
      buyer.classList.remove('mkt-speaking','mkt-no'); buyer.classList.add('mkt-joy');
      drawSteps();celebrate();
      stars.children[sale].className=clean?'mkt-filled':'mkt-helped';
      stars.setAttribute('aria-label', format(g.text.marketCompleted, sale + 1));
      if(clean) {
        const prize=20*cart.length;
        g.bonus(prize);
        const chip=document.createElement('span');
        chip.className='mkt-prize';chip.innerHTML=symbol('star')+'+'+prize;
        $('rim').append(chip);
        effect(chip,[{opacity:0,top:'52%'},{offset:.2,opacity:1,top:'91%'},{offset:.76,opacity:1,top:'86%'},{opacity:0,top:'65%'}],980);
        g.later(()=>chip.remove(),980);
      }
      g.later(()=>{
        bubble.classList.add('mkt-hide');
        buyer.className='mkt-actor mkt-leaving';
        g.later(()=>g.afterSpeech?g.afterSpeech(enter):enter(),g.reduced?60:370);
      },g.reduced?900:950);
    }
    function pick(i,origin=goods[i]) {
      if(done||g.paused||leaving||!goods[i]||!cart[index])return;
      const card=cart[index],el=goods[i],found=stock[i]===card;
      // Every order contains distinct products. A second tap on a packed
      // product is a harmless repeat, even if the next prompt has begun.
      if(el.classList.contains('mkt-packed'))return;
      if(index>=heard){
        effect(stepButtons[index],[{transform:'scale(.85)'},{transform:'none'}],220);
        ann(g.text.marketListenNext);
        return;
      }
      // Debounce only the same wrong product for the same unanswered slot.
      // A correction or another requested product can be tapped immediately.
      if(!found&&lastWrong===i&&g.now()-lastWrongAt<280)return;
      clearNote?.();buyer.classList.remove('mkt-no');
      if(found) {
        const slot=stepButtons[index];
        g.record(card,true,hinted?50:errors?70:100,hinted);
        ++index;errors=0;hinted=false;lastWrong=repeatAfter=-1;
        g.progress(++progress,sum);
        el.classList.remove('mkt-focus','mkt-wrong');
        el.classList.add('mkt-good','mkt-packed');
        el.setAttribute('aria-disabled','true');
        el.querySelector('.mkt-key').innerHTML=symbol('tick');
        drawSteps();show(card);ann(format(g.text.marketCorrect, spokenLabel(card)));
        pack(card,origin,slot);
        g.fx(index===cart.length?'win':'hit');
        if(index===cart.length){complete();return;}
        clearNote=g.later(resetNote,760);
        if(g.level===1&&!playing&&index<heard){
          const target=index,token=request;
          g.later(()=>{if(index===target&&token===request)listen(index);},230);
        }
      } else {
        lastWrong=i;lastWrongAt=g.now();
        errors++;clean=false;
        g.record(card,false,0);g.fx('miss');
        retry.set(card, Math.min(plan.length-1,sale+2));
        el.classList.add('mkt-wrong');buyer.classList.add('mkt-no');
        ann(g.text.marketTryAgain);show(null,true);
        g.later(()=>el.classList.remove('mkt-wrong'),360);
        const target=index,token=request;
        clearNote=g.later(()=>{
          if(index!==target||leaving)return;
          buyer.classList.remove('mkt-no');
          if(errors>=2)reveal(true);
          else resetNote();
          if(token===request)repeatCurrent();
        },370);
      }
    }

    function resetDrag() {
      if(!drag)return;
      drag.card.classList.remove('mkt-grabbed');
      drag.ghost?.remove();
      drag=null;
      game.classList.remove('mkt-grabbing');bubble.classList.remove('mkt-over');
    }
    function inside(el,x,y) {
      const b=el.getBoundingClientRect();
      return x>=b.left&&x<=b.right&&y>=b.top&&y<=b.bottom;
    }
    function dropArea(e) {
      return inside(bubble,e.clientX,e.clientY)||inside(buyer,e.clientX,e.clientY);
    }
    // Pointer capture supports mouse, touch and pen. A tap also works through
    // native button activation on browsers without pointer events.
    stand.addEventListener('pointerdown',e=>{
      const card=e.target.closest('[data-goods]');
      if(!card || drag || !e.isPrimary || e.button!==0 || done || g.paused || leaving || card.classList.contains('mkt-packed'))return;
      noClick=-1;
      drag={card,idx:+card.dataset.goods,id:e.pointerId,x:e.clientX,y:e.clientY};
      try{card.setPointerCapture(e.pointerId);}catch{}
    },options);
    stand.addEventListener('pointermove',e=>{
      if(!drag || e.pointerId!==drag.id)return;
      if(!drag.ghost && Math.hypot(e.clientX-drag.x,e.clientY-drag.y)<10)return;
      const r=game.getBoundingClientRect();
      if(!drag.ghost) {
        drag.ghost=fly(stock[drag.idx],0,0,drag.card.clientWidth*.81);
        drag.card.classList.add('mkt-grabbed');
        game.classList.add('mkt-grabbing');
      }
      drag.ghost.style.left=e.clientX-r.left+'px';
      drag.ghost.style.top=e.clientY-r.top+'px';
      bubble.classList.toggle('mkt-over',dropArea(e));
    },options);
    stand.addEventListener('pointerup',e=>{
      if(!drag || e.pointerId!==drag.id)return;
      noClick=drag.idx;
      if(dropArea(e)||inside(drag.card,e.clientX,e.clientY))pick(drag.idx,drag.ghost||drag.card);
      resetDrag();
    },options);
    stand.addEventListener('pointercancel',resetDrag,options);
    stand.addEventListener('lostpointercapture',resetDrag,options);
    stand.addEventListener('click',e=>{
      const card=e.target.closest('[data-goods]');
      if(!card)return;
      const i=+card.dataset.goods;
      if(e.detail>0 && noClick===i){noClick=-1;return;}
      pick(i);
    },options);
    prompt.addEventListener('click',()=>listen(),options);
    steps.addEventListener('click',e=>{
      const target=e.target.closest('[data-step]');
      if(!target)return;
      const i=+target.dataset.step;
      listen(i);
    },options);
    tip.addEventListener('click',()=>reveal(),options);
    document.addEventListener('keydown',e=>{
      if(done || e.defaultPrevented || g.paused || e.repeat || e.ctrlKey || e.altKey || e.metaKey || drag) return;
      if(/^[1-9]$/.test(e.key)){
        e.preventDefault();pick(Number(e.key)-1);
      } else if(e.code==='KeyR') {
        e.preventDefault();listen();
      } else if(e.code==='KeyH') {
        e.preventDefault();reveal();
      }
    },options);
    g.pause(paused=>{
      game.classList.toggle('mkt-freeze',paused);
      for(const fx of activeEffects) paused?fx.pause():fx.play();
      if(paused)resetDrag();
    });
    const observer=new ResizeObserver(resize);
    observer.observe(game);
    resize();g.progress(0,sum);enter();
    return ()=>{
      done=true;++request;observer.disconnect();resetDrag();
      for(const fx of activeEffects)fx.cancel();
      activeEffects.clear();g.replay(null);
    };
  };
})();
