/* Art: four geometric heroes for the home page, all drawn by code (SVG, vector, any resolution).
   Art.mount(hero, 'a'|'b'|'c'|'d')
   A  zellige: a wall of eight-pointed stars that ripples into place, framing the name
   B  rosace: a monumental 32/16/8-fold rosette that turns slowly, the logo set in its centre
   C  arche: a horseshoe arch, its frame studded with stars, the photos seen through it
   D  mashrabiya: a carved screen of stars, light and photos shining through
   The geometry is exact: the star is the union of two squares (tips at R, notches at
   R·cos45°/cos22.5°), the horseshoe arch is a circle arc of R/cos(20°) past the half circle.
   Only transform and opacity animate. Reduced motion: finished and still. */
(()=>{
const NS='http://www.w3.org/2000/svg',D2R=Math.PI/180;
const REDUCED=()=>!document.documentElement.classList.contains('anim');
const f=n=>+n.toFixed(1);
const NOTCH=Math.cos(Math.PI/4)/Math.cos(Math.PI/8);              /* 0.7654 */
const pol=(cx,cy,r,deg)=>[cx+r*Math.cos(deg*D2R),cy-r*Math.sin(deg*D2R)];
const P=a=>a.map(p=>f(p[0])+','+f(p[1])).join(' ');
const D=a=>'M'+a.map(p=>f(p[0])+' '+f(p[1])).join('L')+'Z';
function star(cx,cy,R,rot=0){const a=[];for(let k=0;k<8;k++){a.push(pol(cx,cy,R,rot+k*45));a.push(pol(cx,cy,R*NOTCH,rot+k*45+22.5))}return a}
const poly=(pts,cls,extra='')=>`<polygon class="${cls}" points="${P(pts)}" ${extra}/>`;
const dist=(x,y,cx,cy)=>Math.hypot(x-cx,y-cy);

/* ------------------------------------------------------------------ A · zellige */
function A(W,H,small,top){
  const R=small?40:62,d=2*R,cx=W/2,cy=top*.5+H*.18;
  const c0=Math.floor(W/2/d)+2,r0=Math.ceil(H/d)+1;
  let out='',maxd=dist(0,0,cx,cy);
  const ox=cx-Math.round(c0)*d-0, oy=0;
  for(let j=-1;j<=r0;j++)for(let i=-c0;i<=c0;i++){
    const x=cx+i*d+(j&1?0:0),y=j*d+R*.5;
    const dl=(dist(x,y,cx,cy)/maxd)*1.5;
    out+=`<g class="pop" style="--d:${f(dl)}s">${poly(star(x,y,R*.97),'zs z'+((i+j)&1))}${poly(star(x,y,R*.97*.5,22.5),'zi')}</g>`;
    const gx=x+R,gy=y+R,gl=(dist(gx,gy,cx,cy)/maxd)*1.5+.15;
    out+=`<g class="pop" style="--d:${f(gl)}s">${poly([pol(gx,gy,R*.4,0),pol(gx,gy,R*.4,90),pol(gx,gy,R*.4,180),pol(gx,gy,R*.4,270)],'zd')}</g>`;
  }
  return `<svg class="artsvg" width="${W}" height="${H}" viewBox="0 0 ${W} ${H}" aria-hidden="true">${out}</svg><i class="veil"></i>`;
}

/* ------------------------------------------------------------------ B · rosace */
function B(W,H,small,top){
  const cx=W/2,cy=small?top-8:top*.5+H*.2,S=Math.round(small?W*1.7:Math.min(Math.max(W,H)*1.05,1700));
  const v=1000,o=500;
  const ring=(n,r1,r2)=>{const a=[];for(let k=0;k<n*2;k++)a.push(pol(o,o,k&1?r2:r1,k*180/n));return a};
  const petals=[];for(let k=0;k<16;k++){const a=k*22.5,p0=pol(o,o,215,a),p1=pol(o,o,440,a),m=(r,t)=>pol(o,o,r,a+t);
    const w=15;petals.push(`<path class="pt" d="M${f(p0[0])} ${f(p0[1])}Q${f(m(330,w)[0])} ${f(m(330,w)[1])} ${f(p1[0])} ${f(p1[1])}Q${f(m(330,-w)[0])} ${f(m(330,-w)[1])} ${f(p0[0])} ${f(p0[1])}Z"/>`)}
  const lay=(cls,body,d,spin)=>`<svg class="rl ${cls} ${spin}" style="--d:${d}s;width:${S}px;height:${S}px;left:${f(cx-S/2)}px;top:${f(cy-S/2)}px" viewBox="0 0 ${v} ${v}">${body}</svg>`;
  return `<defs-holder></defs-holder>`+
   lay('l1',`<defs><radialGradient id="rg1"><stop offset=".6" stop-color="#EDB74A"/><stop offset="1" stop-color="#B4532A"/></radialGradient></defs>`+poly(ring(32,478,420),'r1')+`<circle class="r1l" cx="500" cy="500" r="492"/>`,0,'sa')+
   lay('l2',`<defs><linearGradient id="rg2" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#F6D79A"/><stop offset="1" stop-color="#D9763E"/></linearGradient></defs>`+petals.join(''),.25,'sb')+
   lay('l3',poly(ring(8,360,276),'r3')+poly(ring(8,360,276).map((_,i)=>pol(o,o,i&1?276:360,i*22.5+22.5)),'r3 r3b'),.5,'sa')+
   lay('l4',`<circle class="r4" cx="500" cy="500" r="240"/><circle class="r4l" cx="500" cy="500" r="252"/><circle class="r4l" cx="500" cy="500" r="268"/>`,.75,'');
}

/* ------------------------------------------------------------------ C · arch */
function arch(cx,top,r,delta,bottom,off){
  const rr=r+off,dx=rr*Math.cos(delta*D2R),cy0=top+rr+0,y0=cy0+rr*Math.sin(delta*D2R);
  return {d:`M${f(cx-dx)} ${f(y0)}A${f(rr)} ${f(rr)} 0 1 1 ${f(cx+dx)} ${f(y0)}L${f(cx+dx)} ${f(bottom)}L${f(cx-dx)} ${f(bottom)}Z`,cy0,rr,dx,y0};
}
function C(W,H,small,top){
  const cx=W/2,w=small?W*.92:Math.min(W*.74,820),delta=18,r=(w/2)/Math.cos(delta*D2R)-34,t=small?14:22,bottom=H+40;
  const a0=arch(cx,t,r,delta,bottom,0),a1=arch(cx,t,r,delta,bottom,16),a2=arch(cx,t,r,delta,bottom,34),a3=arch(cx,t,r,delta,bottom,-6);
  /* stars along the middle of the band (offset 25): arc, then straight sides */
  const rc=r+25,cy0=a1.cy0-0;let st='';const step=small?30:42,arcLen=rc*(Math.PI+2*delta*D2R),n=Math.floor(arcLen/step);
  const start=180+delta;       /* degrees from +x, going clockwise over the top: angle decreases from 180+δ... */
  for(let k=0;k<=n;k++){const ang=(180+delta)-k*(180+2*delta)/n,p=pol(cx,a1.cy0,rc,ang);
    st+=`<g class="pop" style="--d:${f(.9+k*.035)}s">${poly(star(p[0],p[1],small?10:14),'as')}</g>`}
  const sx=[a1.dx*(rc/(r+16)),0],ys=a1.y0;let k2=0;
  for(let y=ys+step*.9;y<H;y+=step*.9){for(const s of [-1,1]){const x=cx+s*rc*Math.cos(delta*D2R);st+=`<g class="pop" style="--d:${f(1.2+k2*.05)}s">${poly(star(x,y,small?10:14),'as')}</g>`}k2++}
  const zl=`<g class="spand" clip-path="url(#outcl)">`+(()=>{let o='';const R=small?30:44,d=2*R;for(let j=0;j<Math.ceil(H/d)+1;j++)for(let i=-1;i<=Math.ceil(W/d);i++){const x=i*d+(j&1?R:0),y=j*d;o+=poly(star(x,y,R*.95),'zs2')}return o})()+`</g>`;
  const box=`M-10 -10H${W+10}V${H+60}H-10Z`;
  return {html:`<svg class="artsvg" width="${W}" height="${H}" viewBox="0 0 ${W} ${H}" aria-hidden="true">
   <defs><clipPath id="outcl"><path clip-rule="evenodd" d="${box}${a2.d}"/></clipPath></defs>
   <path class="abg" fill-rule="evenodd" d="${box}${a2.d}"/>${zl}
   <path class="ab3" fill-rule="evenodd" d="${a2.d}${a1.d}"/><path class="ab2" fill-rule="evenodd" d="${a1.d}${a0.d}"/>
   <path class="dw ab1" d="${a0.d}" pathLength="1"/><path class="dw ab0" d="${a3.d}" pathLength="1" style="--d:.2s"/>
   <path class="dw ab4" d="${a2.d}" pathLength="1" style="--d:.4s"/>${st}</svg>`,clip:a0.d};
}

/* ------------------------------------------------------------------ D · mashrabiya */
function Dd(W,H,small,top){
  const R=small?34:50,d=2*R,cx=W/2;let holes='',all='';
  for(let j=-1;j<=Math.ceil(H/d)+1;j++)for(let i=-Math.ceil(W/2/d)-1;i<=Math.ceil(W/2/d)+1;i++){
    const x=cx+i*d,y=j*d+R*.3,s=star(x,y,R*.9),dm=[pol(x+R,y+R,R*.32,0),pol(x+R,y+R,R*.32,90),pol(x+R,y+R,R*.32,180),pol(x+R,y+R,R*.32,270)];
    all+=D(s)+D(dm)}
  return `<svg class="artsvg" width="${W}" height="${H}" viewBox="0 0 ${W} ${H}" aria-hidden="true">
   <path class="screen" fill-rule="evenodd" d="M0 0H${W}V${H}H0Z${all}"/>
   <path class="dw edge" d="${all}" pathLength="1"/></svg>
   <i class="beam b1"></i><i class="beam b2"></i><i class="veil"></i>`;
}

/* ------------------------------------------------------------------ mount */
let cur=null;
function offTop(e,root){let y=0;while(e&&e!==root){y+=e.offsetTop;e=e.offsetParent}return y}
function build(hero,style){
  hero.querySelector('.art')?.remove();hero.classList.remove('art-a','art-b','art-c','art-d');
  const W=hero.clientWidth,H=hero.clientHeight,small=W<700,fd=hero.querySelector('.find'),top=fd?offTop(fd,hero):H*.5;
  const el=document.createElement('div');el.className='art art-'+style;el.setAttribute('aria-hidden','true');
  hero.classList.add('art-'+style);
  if(style==='a')el.innerHTML=A(W,H,small,top);
  else if(style==='b')el.innerHTML=B(W,H,small,top);
  else if(style==='c'){const c=C(W,H,small,top);el.innerHTML=c.html;
    const sl=hero.querySelector('.slides');if(sl){sl.style.clipPath=`path("${c.clip}")`;sl.classList.add('inarch')}}
  else el.innerHTML=Dd(W,H,small,top);
  const sl=hero.querySelector('.slides');if(sl&&style!=='c')sl.style.clipPath='';
  if(sl)sl.after(el);else hero.prepend(el);
  cur={hero,style,W};
  /* pointer light for D: the beams follow the mouse, a little */
  if(style==='d'&&!REDUCED()&&matchMedia('(hover:hover)').matches){
    const b=[...el.querySelectorAll('.beam')];let raf=0,px=.5,py=.5;
    hero.onpointermove=e=>{const r=hero.getBoundingClientRect();px=(e.clientX-r.left)/r.width;py=(e.clientY-r.top)/r.height;if(!raf)raf=requestAnimationFrame(()=>{raf=0;b.forEach((x,i)=>x.style.translate=`${f((px-.5)*(i?-120:160))}px ${f((py-.5)*(i?-60:90))}px`)})}}
  if('IntersectionObserver' in window){const io=new IntersectionObserver(es=>el.classList.toggle('off',!es[0].isIntersecting));io.observe(hero)}
}
let rz=0;
addEventListener('resize',()=>{clearTimeout(rz);rz=setTimeout(()=>{if(cur&&document.body.contains(cur.hero)&&Math.abs(cur.hero.clientWidth-cur.W)>20)build(cur.hero,cur.style)},160)},{passive:true});
window.Art={mount(hero,style){if(!hero||!/^[abcd]$/.test(style))return;
  const go=()=>build(hero,style);go();
  if('ResizeObserver' in window){let h=hero.clientHeight;new ResizeObserver(()=>{if(Math.abs(hero.clientHeight-h)>40){h=hero.clientHeight;clearTimeout(rz);rz=setTimeout(go,120)}}).observe(hero)}}};
})();
