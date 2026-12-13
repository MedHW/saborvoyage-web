/* Sky: the construction drawing behind the home page hero, and the sun that crosses it.
   Everything is computed here from a few numbers, nothing is a picture:
   - a ring of radius R, graduated every 5 degrees like a protractor (the sun's orbit)
   - the eight-fold rose built with compass and ruler: circles R, R·cos(π/8)... see rose()
   - a tiling of eight-pointed stars (two squares turned by 45 degrees), lit around the sun
   The sun rides the upper half of the ring from east (right) to west (left). Its position comes
   from the scroll; the sky layers cross-fade (opacity only), the rose turns 45 degrees (its own
   symmetry, so it ends exactly as it started). Only transform and opacity move. With reduced
   motion the drawing is complete and still. */
(()=>{
const NS='http://www.w3.org/2000/svg',TAU=Math.PI*2,D2R=Math.PI/180;
const f=n=>+n.toFixed(2);
const REDUCED=!document.documentElement.classList.contains('anim');
const clamp=(x,a=0,b=1)=>Math.min(b,Math.max(a,x));
const pt=(r,deg)=>[500+r*Math.cos(deg*D2R),500-r*Math.sin(deg*D2R)];
const poly=a=>a.map(p=>f(p[0])+','+f(p[1])).join(' ');
const ring=(r,k)=>Array.from({length:k},(_,i)=>pt(r,i*360/k));

/* ---- the numbers of the figure (unit: viewBox, R = 430) ---- */
const R=430;
const R_IN=R*Math.cos(Math.PI/4)/Math.cos(Math.PI/8);   /* where the two squares cross: R·cos45°/cos22.5° */
const R_TAN=R*Math.cos(Math.PI/4);                       /* circle tangent to the sides of both squares */

function dial(){
  let t='';
  for(let i=0;i<72;i++){const a=i*5,big=a%45===0,mid=a%15===0,len=big?24:mid?15:8,p=pt(R+4,a),q=pt(R+4+len,a);
    t+=`M${f(p[0])} ${f(p[1])}L${f(q[0])} ${f(q[1])}`}
  const lab=[[0,'0°'],[45,'45°'],[90,'90°'],[135,'135°'],[180,'180°']].map(([a,s])=>{const p=pt(R+46,a);
    return `<text x="${f(p[0])}" y="${f(p[1]+4)}" text-anchor="middle">${s}</text>`}).join('');
  return `<svg class="dial" viewBox="0 0 1000 1000" aria-hidden="true">
   <circle class="dw k1" cx="500" cy="500" r="${R}" pathLength="1"/>
   <path class="ticks" d="${t}"/>
   <line class="dw k2 hz" x1="${500-R-20}" y1="500" x2="${500+R+20}" y2="500" pathLength="1"/>
   <g class="lab notranslate">${lab}</g></svg>`;
}

function rose(){
  const c=[];                       /* construction: compass circles and bisecting lines, thin */
  c.push(`<circle class="dw cn" style="--d:.5s" cx="500" cy="500" r="${f(R_IN)}" pathLength="1"/>`);
  c.push(`<circle class="dw cn" style="--d:.7s" cx="500" cy="500" r="${f(R_TAN)}" pathLength="1"/>`);
  for(let k=0;k<8;k++){const p=pt(R/2,k*45);   /* eight circles through the centre, each touching the ring */
    c.push(`<circle class="dw cn" style="--d:${f(.8+k*.1)}s" cx="${f(p[0])}" cy="${f(p[1])}" r="${R/2}" pathLength="1"/>`)}
  for(let k=0;k<4;k++){const a=k*45,p=pt(R,a),q=pt(R,a+180);
    c.push(`<line class="dw cn" style="--d:${f(.6+k*.12)}s" x1="${f(p[0])}" y1="${f(p[1])}" x2="${f(q[0])}" y2="${f(q[1])}" pathLength="1"/>`)}
  for(let k=0;k<4;k++){const a=22.5+k*45,p=pt(R_IN,a),q=pt(R_IN,a+180);
    c.push(`<line class="dw cn" style="--d:${f(.9+k*.12)}s" x1="${f(p[0])}" y1="${f(p[1])}" x2="${f(q[0])}" y2="${f(q[1])}" pathLength="1"/>`)}
  /* the figure: two squares (the octagram {8/2}), the inner star {8/3}, the petals, the heart */
  const A=ring(R,4),B=A.map((_,i)=>pt(R,45+i*90));
  const star=[];for(let k=0;k<8;k++){star.push(pt(R,k*45));star.push(pt(R_IN,k*45+22.5))}
  const inner=ring(R_IN,8).map((_,i)=>pt(R_IN,22.5+i*45));
  let s38='';for(let i=0;i<8;i++){const p=inner[i],q=inner[(i+3)%8];s38+=`M${f(p[0])} ${f(p[1])}L${f(q[0])} ${f(q[1])}`}
  const L=R*.5,h=R*.095,rho=(h*h+L*L/4)/(2*h);
  const petal=`M500 500A${f(rho)} ${f(rho)} 0 0 1 ${f(500+L)} 500A${f(rho)} ${f(rho)} 0 0 1 500 500Z`;
  let petals='';for(let k=0;k<8;k++)petals+=`<path class="dw fg" style="--d:${f(3+k*.12)}s" d="${petal}" transform="rotate(${-k*45} 500 500)" pathLength="1"/>`;
  const heart=poly(ring(R*.13,8).map((_,i)=>pt(R*.13,22.5+i*45)));
  /* the 45° construction mark */
  const a0=pt(150,0),a1=pt(150,45),m=pt(176,22.5);
  return `<svg class="rose" viewBox="0 0 1000 1000" aria-hidden="true">
   <defs><radialGradient id="svg-g" cx="50%" cy="50%" r="50%"><stop offset="0" stop-color="#EDB74A" stop-opacity=".30"/><stop offset="1" stop-color="#D9963A" stop-opacity=".06"/></radialGradient></defs>
   <polygon class="fill" points="${poly(star)}"/>
   <g class="cons">${c.join('')}</g>
   <g class="fig">
    <polygon class="dw fg" style="--d:1.9s" points="${poly(A)}" pathLength="1"/>
    <polygon class="dw fg" style="--d:2.2s" points="${poly(B)}" pathLength="1"/>
    <path class="dw fg" style="--d:2.6s" d="${s38}" pathLength="1"/>
    ${petals}
    <polygon class="dw fg" style="--d:3.9s" points="${heart}" pathLength="1"/>
   </g>
   <g class="note notranslate"><path class="dw" style="--d:1.2s" d="M${f(a0[0])} ${f(a0[1])}A150 150 0 0 0 ${f(a1[0])} ${f(a1[1])}" pathLength="1"/>
    <text x="${f(m[0])}" y="${f(m[1]+4)}">45°</text>
    <text x="${f(500+R*.25)}" y="486" text-anchor="middle">R</text></g></svg>`;
}

/* tile of the lattice: star (two squares) whose tips touch the tips of its neighbours */
function lattice(id,rs){
  const T=2*rs,c=rs,q=rs*Math.SQRT1_2;
  const A=`${T},${c} ${c},${T} 0,${c} ${c},0`;
  const B=`${f(c+q)},${f(c+q)} ${f(c-q)},${f(c+q)} ${f(c-q)},${f(c-q)} ${f(c+q)},${f(c-q)}`;
  const ri=rs*Math.cos(Math.PI/4)/Math.cos(Math.PI/8);
  const O=Array.from({length:8},(_,i)=>{const a=(22.5+i*45)*D2R;return f(c+ri*Math.cos(a))+','+f(c-ri*Math.sin(a))}).join(' ');
  return `<svg class="latt" width="100%" height="100%" aria-hidden="true"><defs><pattern id="${id}" width="${f(T)}" height="${f(T)}" patternUnits="userSpaceOnUse">
   <g fill="none" stroke-width="${rs>46?1.1:.9}" stroke-linejoin="round"><polygon points="${A}"/><polygon points="${B}"/><polygon points="${O}" opacity=".7"/></g></pattern></defs>
   <rect width="100%" height="100%" fill="url(#${id})"/></svg>`;
}

let S=null;   /* current figure: elements and measures */
function build(hero){
  hero.querySelector('.sky')?.remove();
  const el=document.createElement('div');el.className='sky';el.setAttribute('aria-hidden','true');
  const small=innerWidth<700,rs=small?34:48;
  el.innerHTML=`<i class="sk dawn"></i><i class="sk noon"></i><i class="sk dusk"></i>
   ${lattice('lt0',rs)}
   <div class="lit"><svg class="latt" width="100%" height="100%" aria-hidden="true"><rect width="100%" height="100%" fill="url(#lt0)"/></svg></div>
   ${dial()}${rose()}
   <div class="sun"><i class="halo"></i><i class="orb"></i></div>`;
  /* the photo carousel (if any) stays below: the sky goes right after it */
  const sl=hero.querySelector('.slides');if(sl)sl.after(el);else hero.prepend(el);
  S={hero,el,dial:el.querySelector('.dial'),rose:el.querySelector('.rose'),lit:el.querySelector('.lit'),latt:el.querySelector('.lit .latt'),sun:el.querySelector('.sun'),
     sk:[...el.querySelectorAll('.sk')],W:0,H:0,cx:0,cy:0,r:0,L:0,intro:REDUCED?.4:0,u:-1};
  measure();
  if('ResizeObserver' in window){let w=hero.clientWidth;new ResizeObserver(()=>{if(S&&S.hero===hero){measure();frame(true)}}).observe(hero.querySelector('.find')||hero)}
  if(!REDUCED){const t0=performance.now(),D=2600,from=0,to=.17;
    const step=t=>{if(!S||S.hero!==hero||!document.body.contains(hero))return;const k=clamp((t-t0)/D),e=1-Math.pow(1-k,3);S.intro=from+(to-from)*e;frame(true);if(k<1)requestAnimationFrame(step)};
    setTimeout(()=>requestAnimationFrame(step),350)}
  else S.intro=.42;
  frame(true);
}
/* the horizon is the top edge of the search card: the sun rises and sets behind it */
function offTop(e,root){let y=0;while(e&&e!==root){y+=e.offsetTop;e=e.offsetParent}return y}
function measure(){
  if(!S)return;const h=S.hero,W=h.clientWidth,H=h.clientHeight,small=W<700;
  const fd=h.querySelector('.find'),cy=fd?offTop(fd,h)-(small?6:10):H*.5;
  const Sz=Math.round(Math.min(W*(small?1.0:.9),(cy+30)*2.12,1000));
  const d=S.dial,r=S.rose;
  for(const e of [d,r]){e.style.width=e.style.height=Sz+'px';e.style.left=(W/2-Sz/2)+'px';e.style.top=(cy-Sz/2)+'px'}
  S.W=W;S.H=H;S.cx=W/2;S.cy=cy;S.r=R/1000*Sz;S.Sz=Sz;S.L=Math.round(small?700:1000);
  S.lit.style.width=S.lit.style.height=S.L+'px';
  S.u=-1;
}
function frame(force){
  if(!S)return;const h=S.hero;
  const hb=h.getBoundingClientRect(),H=S.H||1;
  const k=REDUCED?0:clamp(-hb.top/(H*.92));
  const u=clamp(S.intro+(.95-.17)*k,0,1);
  if(!force&&Math.abs(u-S.u)<.0004)return;S.u=u;
  const th=u*Math.PI,x=S.cx+S.r*Math.cos(th),y=S.cy-S.r*Math.sin(th);
  S.sun.style.transform=`translate3d(${f(x)}px,${f(y)}px,0)`;
  S.sun.style.opacity=f(clamp(u/.05)*clamp((1-u)/.05));
  S.lit.style.transform=`translate3d(${f(x-S.L/2)}px,${f(y-S.L/2)}px,0)`;
  S.latt.style.transform=`translate3d(${f(S.L/2-x)}px,${f(S.L/2-y)}px,0)`;
  const dawn=clamp(1-u/.5),dusk=clamp((u-.5)/.5),noon=Math.pow(Math.sin(Math.PI*u),1.4);
  S.sk[0].style.opacity=f(dawn);S.sk[1].style.opacity=f(noon);S.sk[2].style.opacity=f(dusk);
}

/* the thin sun line under the header: whole-page progress, east to west, plus the golden-hour grade */
let M=null;
function marker(){
  if(M)return;const hd=document.querySelector('header.top');if(!hd)return;
  const g=document.createElement('div');g.className='sunline';g.setAttribute('aria-hidden','true');
  g.innerHTML='<i class="tr"></i><i class="dot"></i>';hd.appendChild(g);
  const tint=document.createElement('div');tint.className='grade';tint.setAttribute('aria-hidden','true');document.body.appendChild(tint);
  M={g,tr:g.querySelector('.tr'),dot:g.querySelector('.dot'),tint,p:-1};
}
function page(){
  if(!M)return;const de=document.documentElement,max=de.scrollHeight-innerHeight,p=max>0?clamp(scrollY/max):0;
  if(Math.abs(p-M.p)<.0008)return;M.p=p;
  const w=M.g.clientWidth;
  M.dot.style.transform=`translate3d(${f(-p*(w-8))}px,0,0)`;M.tr.style.transform=`scaleX(${f(p)})`;
  const s=clamp((p-.45)/.55);M.tint.style.opacity=f(s*s*(3-2*s));
}

let ticking=false;
function onScroll(){if(ticking)return;ticking=true;requestAnimationFrame(()=>{ticking=false;if(!REDUCED){page();if(S&&document.body.contains(S.hero)){const b=S.hero.getBoundingClientRect();if(b.bottom>-50)frame()}}})}
let rz=0;
addEventListener('resize',()=>{clearTimeout(rz);rz=setTimeout(()=>{if(S&&document.body.contains(S.hero)){const small=S.W<700,now=S.hero.clientWidth<700;if(small!==now)build(S.hero);else{measure();frame(true)}}page()},120)},{passive:true});
addEventListener('scroll',onScroll,{passive:true});

window.Sky={
  mount(hero){if(!hero)return;marker();build(hero);page()},
  /* the floating WhatsApp button, always on screen */
  fab(url,label){
    let a=document.getElementById('wafab');
    if(!a){a=document.createElement('a');a.id='wafab';a.className='wafab';a.target='_blank';a.rel='noopener';
      a.innerHTML='<svg viewBox="0 0 32 32" width="30" height="30" aria-hidden="true"><path fill="#fff" d="M16.04 4C9.4 4 4 9.38 4 16.01c0 2.12.55 4.18 1.6 6L4 28l6.16-1.58A12.03 12.03 0 0 0 16.04 28C22.68 28 28 22.64 28 16.01 28 9.38 22.68 4 16.04 4Zm0 21.97c-1.8 0-3.56-.49-5.1-1.4l-.37-.22-3.66.94.98-3.56-.24-.37a9.9 9.9 0 0 1-1.52-5.34c0-5.5 4.5-9.97 10-9.97 5.52 0 10 4.47 10 9.97s-4.48 9.95-10.09 9.95Zm5.5-7.46c-.3-.15-1.78-.88-2.06-.98-.28-.1-.48-.15-.68.15-.2.3-.78.98-.96 1.18-.18.2-.35.22-.65.07-.3-.15-1.27-.47-2.42-1.5a9.1 9.1 0 0 1-1.68-2.08c-.18-.3-.02-.47.13-.62.14-.13.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.38-.03-.53-.07-.15-.68-1.64-.93-2.25-.25-.58-.5-.5-.68-.5h-.58c-.2 0-.53.08-.8.38-.28.3-1.06 1.03-1.06 2.5s1.08 2.9 1.23 3.1c.15.2 2.12 3.23 5.13 4.53.72.3 1.28.5 1.72.64.72.23 1.38.2 1.9.12.58-.09 1.78-.72 2.03-1.43.25-.7.25-1.3.18-1.43-.08-.12-.28-.2-.58-.35Z"/></svg>';
      document.body.appendChild(a)}
    a.href=url;a.setAttribute('aria-label',label);a.title=label;
  }
};
})();
