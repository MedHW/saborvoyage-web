/* La vie sur la carte dessinée de Marrakech : calèches, voitures, passants (utilisé par stays-map.js, vue « axo »).
   StaysLife.on(map,{url,ll}) ajoute un canvas entre le dessin et les repères ; il ne capte jamais le doigt.
   Données : img/axo/vida.json (trajets en pixels de l'image, vitesse, nombre) et vida.webp (planche de personnages).
   Sobre en ressources : seuls les éléments à l'écran sont dessinés, 30 images/s, et tout s'arrête si la carte n'est pas visible,
   si l'onglet est caché ou si le visiteur a demandé moins d'animations. Sans données, la carte reste simplement immobile. */
(()=>{
const TAU=Math.PI*2,clamp=(v,a,b)=>v<a?a:v>b?b:v;
/* pastilles : à quel zoom (pixels d'écran par pixel d'image) chaque famille apparaît */
const FROM={calesa:.075,coche:.13,taxi:.13,moto:.2,peaton:.2};
let data=null;
function load(url,off,rev){
  if(data)return data;
  data=(async()=>{
    const r=await fetch(url+'vida.json'+rev);if(!r.ok)throw new Error('vida');
    const j=await r.json(),img=new Image();img.src=url+(j.atlas||'vida.webp')+rev;await img.decode();
    j.paths=(j.paths||[]).filter(p=>j.sprites&&j.sprites[p.kind]&&p.pts&&p.pts.length>1).map(p=>prep(p,(j.off||[0,0])[0]-off[0],(j.off||[0,0])[1]-off[1]));
    return {j,img}})();
  data.catch(()=>{data=null});
  return data}
/* longueurs cumulées et cadre de chaque trajet, calculés une fois */
function prep(p,ox,oy){
  const P=p.pts,n=P.length+(p.loop?1:0),q=new Float32Array(n*4);let L=0,x0=1e9,y0=1e9,x1=-1e9,y1=-1e9;
  for(let i=0;i<n;i++){const a=P[i%P.length];if(i){const b=P[i-1];L+=Math.hypot(a[0]-b[0],(a[1]-b[1])*2)}/* longueur au sol : le dessin écrase la profondeur de moitié */
    q.set([a[0]-ox,a[1]-oy,L,a[2]===0?0:1],i*4);x0=Math.min(x0,a[0]-ox);x1=Math.max(x1,a[0]-ox);y0=Math.min(y0,a[1]-oy);y1=Math.max(y1,a[1]-oy)}
  return {k:p.kind,q,n,L,loop:!!p.loop,c:Math.max(1,p.n|0),v:p.v||12,box:[x0,y0,x1,y1]}}
function at(p,d,o){
  const q=p.q;let a=0,b=p.n-1;
  while(b-a>1){const m=(a+b)>>1;if(q[m*4+2]<=d)a=m;else b=m}
  const i=a*4,j=b*4,f=(d-q[i+2])/((q[j+2]-q[i+2])||1);
  o.x=q[i]+(q[j]-q[i])*f;o.y=q[i+1]+(q[j+1]-q[i+1])*f;o.s=q[i+3]&&q[j+3];return o}

function on(map,opt){
  if(!opt||map._life)return map._life;
  const calm=(()=>{try{return matchMedia('(prefers-reduced-motion: reduce)')}catch(e){return {matches:false}}})();
  const host=map.getCanvas().parentNode,cv=document.createElement('canvas'),g=cv.getContext('2d');
  cv.className='sm-life';cv.setAttribute('aria-hidden','true');map.getCanvas().after(cv);
  const L={go:true,seen:true,raf:0,last:0,t:0,d:null,cars:[],dead:false},o={x:0,y:0,s:1},w={x:0,y:0,s:1},DPR=Math.min(window.devicePixelRatio||1,2);
  let W=0,H=0;
  const size=()=>{W=host.clientWidth||map.getContainer().clientWidth;H=map.getContainer().clientHeight;cv.width=Math.round(W*DPR);cv.height=Math.round(H*DPR);cv.style.width=W+'px';cv.style.height=H+'px'};
  const O=opt.ll(0,0),U=opt.ll(1000,1000);
  function draw(){
    if(!L.d||!W)return;
    const {j,img}=L.d,a=map.project(O),b=map.project(U),k=(b.x-a.x)/1000,ky=(b.y-a.y)/1000;
    /* taille à l'écran : volontairement plus grands que nature, sinon une calèche ferait deux pixels */
    const big=clamp(30*Math.pow(k/.3,.55),20,58),m=60/k,vx0=-a.x/k-m,vy0=-a.y/ky-m,vx1=(W-a.x)/k+m,vy1=(H-a.y)/ky+m;
    g.setTransform(1,0,0,1,0,0);g.clearRect(0,0,cv.width,cv.height);g.imageSmoothingQuality='high';
    /* petit écran : la vie commence de plus loin, avec moins de monde pour rester lisible */
    const cap=W<720?70:150,list=[],near=W<720?.6:1,part=clamp(k/.2,.35,1);
    for(const c of L.cars){
      const p=c.p,B=p.box,from=(FROM[p.k]||0)*near;
      if(k<from||c.u>part||B[0]>vx1||B[2]<vx0||B[1]>vy1||B[3]<vy0||list.length>=cap)continue;
      const d=(c.o+L.t*c.v)%p.L;at(p,d,o);
      if(o.x<vx0||o.x>vx1||o.y<vy0||o.y>vy1)continue;
      /* caché derrière un bâtiment : il s'efface en douceur, comme aux deux bouts d'un trajet ouvert */
      const end=p.loop?1:clamp(Math.min(d,p.L-d)/14,0,1);
      c.a+=((o.s?1:0)-c.a)*.18;const al=Math.min(c.a,end,clamp((k-from)/.02,0,1));
      if(al<.03)continue;
      at(p,Math.min(p.L,d+5),w);const dx=w.x-o.x,dy=(w.y-o.y)*2;
      if(Math.abs(dx)+Math.abs(dy)>.01){let e=Math.atan2(dy,dx)-c.h;e-=Math.round(e/TAU)*TAU;c.h+=c.f?e*.25:e;c.f=1}
      list.push({c,x:a.x+o.x*k,y:a.y+o.y*ky,al})}
    list.sort((p,q)=>p.y-q.y);
    for(const {c,x,y,al} of list){
      const s=j.sprites[c.p.k],z=big*(s.size||.5)/s.w,dir=((Math.round(c.h/TAU*s.dirs)%s.dirs)+s.dirs)%s.dirs,fr=Math.floor((L.t+c.o)*(s.fps||8))%(s.frames||1);
      g.globalAlpha=al;g.setTransform(DPR*z,0,0,DPR*z,(x-s.ax*z)*DPR,(y-s.ay*z)*DPR);
      g.drawImage(img,s.x+fr*s.w,s.y+(c.i*s.dirs+dir)*s.h,s.w,s.h,0,0,s.w,s.h)}
    g.globalAlpha=1}
  const alive=()=>L.go&&L.seen&&!document.hidden&&!calm.matches&&!L.dead;
  const step=n=>{L.raf=0;if(!alive())return;
    const dt=n-L.last;if(dt>30){L.last=n;L.t+=Math.min(dt,80)/1000;draw()}
    L.raf=requestAnimationFrame(step)};
  const kick=()=>{if(L.d&&!L.raf&&alive()){L.last=performance.now();L.raf=requestAnimationFrame(step)}};
  map.on('move',draw);map.on('resize',()=>{size();draw()});
  document.addEventListener('visibilitychange',kick);
  try{calm.addEventListener('change',()=>{draw();kick()})}catch(e){}
  try{const io=new IntersectionObserver(es=>{L.seen=es[es.length-1].isIntersecting;kick()});io.observe(cv.parentNode.parentNode)}catch(e){}
  map.once('remove',()=>{L.dead=true;cancelAnimationFrame(L.raf)});
  load(opt.url,opt.off||[0,0],opt.rev?'?v='+opt.rev:'').then(d=>{if(L.dead)return;L.d=d;
    /* départs répartis sur le trajet, allures un peu différentes */
    d.j.paths.forEach((p,pi)=>{const s=d.j.sprites[p.k];for(let i=0;i<p.c;i++){const r=((pi*7919+i*104729)%997)/997;
      L.cars.push({p,o:p.L*((i+r*.6)/p.c),v:p.v*(.88+r*.24),i:Math.floor(r*997)%(s.variants||1),u:((pi*31+i*61)%97)/97,h:0,f:0,a:1})}});
    L.cars.sort((a,b)=>(a.p.k==='calesa'?0:1)-(b.p.k==='calesa'?0:1));/* les calèches d'abord quand il faut limiter */
    size();draw();cv.classList.add('ok');kick()}).catch(()=>cv.remove());
  return map._life={run(v){L.go=v;kick()},draw,count:()=>L.cars.length}}
window.StaysLife={on};
})();
