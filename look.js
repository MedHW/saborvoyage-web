/* Look «Sobre»: Look.mount(hero, 'a'|'b'|'c'|'d') switches the site to the quiet skin (look.css)
   and builds the one geometric element of each hero:
   A  the photo inside a riad arch (horseshoe, 12° past the half circle) with a brass hairline
   B  a small eight-pointed star above the words, on a full photograph
   C  plaster relief: the star tiling carved tone on tone (light edge up-left, shade down-right)
   D  a band of stars on the seam between the ink panel and the photograph
   Star: union of two squares, tips at R, notches at R·cos45°/cos22.5°. */
(()=>{
const D2R=Math.PI/180,NOTCH=Math.cos(Math.PI/4)/Math.cos(Math.PI/8),f=n=>+n.toFixed(1);
const pol=(cx,cy,r,d)=>[cx+r*Math.cos(d*D2R),cy-r*Math.sin(d*D2R)];
function star(cx,cy,R,n=NOTCH){const a=[];for(let k=0;k<8;k++){a.push(pol(cx,cy,R,k*45));a.push(pol(cx,cy,R*n,k*45+22.5))}return a}
const P=a=>a.map(p=>f(p[0])+','+f(p[1])).join(' ');
const MARK='<svg class="lk-mark" viewBox="-12 -12 24 24" aria-hidden="true"><polygon points="'+P(star(0,0,11))+'" fill="none" stroke="currentColor" stroke-width="1"/></svg>';
function offTop(e,root){let y=0;while(e&&e!==root){y+=e.offsetTop;e=e.offsetParent}return y}

/* horseshoe arch in a w×h box, top tangent at y=o; o>0 grows it outward by o */
function arch(w,h,o,closed){
  const d=12*D2R,r=(w/2)/Math.cos(d),R=r+o,cx=w/2,cy=r,x=R*Math.cos(d),y=cy+R*Math.sin(d);
  return `M${f(cx-x)} ${f(h+o)}L${f(cx-x)} ${f(y)}A${f(R)} ${f(R)} 0 1 1 ${f(cx+x)} ${f(y)}L${f(cx+x)} ${f(h+o)}`+(closed?'Z':'');
}
function layA(hero){
  const sl=hero.querySelector('.slides'),fd=hero.querySelector('.find');if(!sl||!fd)return;
  const W=hero.clientWidth,small=W<900,ft=offTop(fd,hero);
  let x,y,w,h;
  if(small){const sv=hero.querySelector('.svc');x=20;w=W-40;y=(sv?offTop(sv,hero)+sv.offsetHeight:180)+26;h=ft+70-y}
  else{const right=Math.min(W,(W+1240)/2)-20;w=Math.min(500,W*.36);x=right-w;y=40;h=ft+110-y}
  Object.assign(sl.style,{left:x+'px',top:y+'px',width:w+'px',height:h+'px',clipPath:`path("${arch(w,h,0,true)}")`});
  sl.classList.add('lk-photo');
  let ln=hero.querySelector('.archline');if(!ln){ln=document.createElementNS('http://www.w3.org/2000/svg','svg');ln.setAttribute('class','archline');ln.setAttribute('aria-hidden','true');sl.after(ln)}
  const o=small?8:12;Object.assign(ln.style,{left:x+'px',top:y-o+'px',width:w+'px',height:h+o+'px'});
  ln.setAttribute('viewBox',`0 ${-o} ${w} ${h+o}`);ln.innerHTML=`<path class="lk-line" pathLength="1" d="${arch(w,h-o*0,o,false)}"/>`;
}
function relief(hero){
  const W=hero.clientWidth,R=W<900?34:48,T=2*R,c=R,s=P(star(c,c,R*.96)),i=P(star(c,c,R*.96*.5).map(p=>p));
  const el=document.createElement('div');el.className='relief';el.setAttribute('aria-hidden','true');
  el.innerHTML=`<svg width="100%" height="100%"><defs><pattern id="lkp" width="${T}" height="${T}" patternUnits="userSpaceOnUse" x="${f(W/2-c)}" y="-${f(c*.4)}">
   <g transform="translate(1 1.2)"><polygon class="lo" points="${s}"/><polygon class="lo" points="${i}"/></g>
   <g transform="translate(-.6 -.6)"><polygon class="hi" points="${s}"/><polygon class="hi" points="${i}"/></g></pattern></defs>
   <rect width="100%" height="100%" fill="url(#lkp)"/></svg>`;
  hero.prepend(el);
}
function band(hero){
  const sl=hero.querySelector('.slides');if(!sl)return;
  const W=hero.clientWidth,H=hero.clientHeight,small=W<900,R=small?10:11,T=small?30:32;
  const el=document.createElement('div');el.className='band8';el.setAttribute('aria-hidden','true');
  const tile=`<pattern id="lkb" width="${T}" height="${T}" patternUnits="userSpaceOnUse"><polygon class="s" points="${P(star(T/2,T/2,R,.52))}"/></pattern>`;
  if(small)Object.assign(el.style,{left:0,right:0,top:(250-T/2)+'px',height:T+'px'});
  else Object.assign(el.style,{top:0,bottom:0,left:f(W*.56-T/2)+'px',width:T+'px'});
  el.innerHTML=`<svg width="100%" height="100%"><defs>${tile}</defs><rect width="100%" height="100%" fill="#1A1512"/><rect width="100%" height="100%" fill="url(#lkb)"/></svg>`;
  sl.after(el);
}
let cur=null,rz=0;
function build(hero,v){
  hero.querySelectorAll('.relief,.band8,.archline,.lk-mark').forEach(e=>e.remove());
  const sl=hero.querySelector('.slides');if(sl){sl.removeAttribute('style');sl.classList.remove('lk-photo')}
  if(v==='a')layA(hero);
  if(v==='b'){const s=hero.querySelector('.slogan');if(s)s.insertAdjacentHTML('beforebegin',MARK)}
  if(v==='c')relief(hero);
  if(v==='d'){if(sl&&hero.clientWidth>=900)sl.classList.add('lk-photo');band(hero)}
  cur={hero,v,W:hero.clientWidth};
}
addEventListener('resize',()=>{clearTimeout(rz);rz=setTimeout(()=>{if(cur&&document.body.contains(cur.hero)&&Math.abs(cur.hero.clientWidth-cur.W)>20)build(cur.hero,cur.v)},150)},{passive:true});
window.Look={mount(hero,v){
  if(!hero||!/^[abcd]$/.test(v))return;
  if(!document.getElementById('lk-font')){const l=document.createElement('link');l.id='lk-font';l.rel='stylesheet';l.href='https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&display=swap';document.head.appendChild(l)}
  document.documentElement.classList.add('look');
  hero.classList.remove('lk-a','lk-b','lk-c','lk-d');hero.classList.add('lk-'+v);
  build(hero,v);
  /* fonts and photos change the height: lay out again once they are in */
  document.fonts&&document.fonts.ready.then(()=>{if(cur&&cur.hero===hero)build(hero,v)});
  if('ResizeObserver' in window){let h=hero.clientHeight;new ResizeObserver(()=>{if(Math.abs(hero.clientHeight-h)>30){h=hero.clientHeight;clearTimeout(rz);rz=setTimeout(()=>build(hero,v),120)}}).observe(hero)}
}};
})();
