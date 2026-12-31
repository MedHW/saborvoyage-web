/* Carte du trajet A → B, façon VTC, aux couleurs du site (papier, encre, arcille, ocre).
   - Route.live(slot) : une seule carte, qui suit la saisie. Départ choisi → le point apparaît ; destination choisie → le tracé se dessine.
   - Route.mount(el,a,b,info) : la même carte, fixe, pour le récapitulatif de réservation.
   Fonds de carte : OpenFreeMap (gratuit, sans clé). Tracé routier : OSRM public. MapLibre est chargé seulement quand une carte s'affiche.
   La carte ne capte jamais le doigt : interactive:false, la page défile normalement. Sans WebGL, sans réseau ou si les tuiles tardent :
   schéma SVG net, et le calcul de distance et de prix n'en dépend pas. */
(()=>{
const V=window.SV_MAPLIB||((window.SV_IMG||'')+'vendor/maplibre/');
const STYLE='https://tiles.openfreemap.org/styles/positron';
const ACC='#B4532A',INK='#2A1610',OCRE='#EDB74A';
const esc=s=>String(s).replace(/[&<>"]/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[m]));
const still=()=>{try{return matchMedia('(prefers-reduced-motion: reduce)').matches}catch(e){return false}};
const ok=p=>p&&p.lat!=null&&p.lng!=null&&isFinite(p.lat)&&isFinite(p.lng);
const ease=t=>t<.5?4*t*t*t:1-Math.pow(-2*t+2,3)/2;
let lib=null;
function load(){
  if(window.maplibregl)return Promise.resolve(window.maplibregl);
  if(lib)return lib;
  lib=new Promise((res,rej)=>{
    const l=document.createElement('link');l.rel='stylesheet';l.href=V+'maplibre-gl.css';document.head.appendChild(l);
    const s=document.createElement('script');s.src=V+'maplibre-gl.js';s.onload=()=>res(window.maplibregl);s.onerror=()=>{lib=null;rej(new Error('maplibre'))};document.head.appendChild(s)});
  return lib}
function webgl(){try{const c=document.createElement('canvas');return !!(c.getContext('webgl2')||c.getContext('webgl'))}catch(e){return false}}

/* ---------- tracé routier ---------- */
const cache=new Map();
const hav=(a,b)=>{const R=6371,r=Math.PI/180,dx=(b[0]-a[0])*r*Math.cos((a[1]+b[1])*r/2),dy=(b[1]-a[1])*r;return Math.sqrt(dx*dx+dy*dy)*R};
/* au plus n points, répartis à égale distance : le dessin reste fluide même sur 500 km */
function resample(c,n){
  const cum=[0];for(let i=1;i<c.length;i++)cum.push(cum[i-1]+hav(c[i-1],c[i]));
  const L=cum[cum.length-1]||1e-6,out=[],m=Math.min(n,c.length>n?n:c.length*3);
  let j=1;
  for(let k=0;k<=m;k++){const d=L*k/m;while(j<c.length-1&&cum[j]<d)j++;
    const s=(cum[j]-cum[j-1])||1e-9,u=Math.min(1,Math.max(0,(d-cum[j-1])/s));
    out.push([c[j-1][0]+(c[j][0]-c[j-1][0])*u,c[j-1][1]+(c[j][1]-c[j-1][1])*u])}
  return {c:out,len:L}}
async function line(a,b,sig){
  const k=[a.lat,a.lng,b.lat,b.lng].map(x=>(+x).toFixed(5)).join(',');
  if(cache.has(k))return cache.get(k);
  let c=null,dist=null,dur=null;
  const near=hav([a.lng,a.lat],[b.lng,b.lat])<60;
  try{
    const ctl=new AbortController(),t=setTimeout(()=>ctl.abort(),7000);
    sig&&sig.addEventListener('abort',()=>ctl.abort(),{once:true});
    const r=await fetch('https://router.project-osrm.org/route/v1/driving/'+a.lng+','+a.lat+';'+b.lng+','+b.lat+'?overview='+(near?'full':'simplified')+'&geometries=geojson',{signal:ctl.signal,credentials:'omit'});
    clearTimeout(t);
    if(r.ok){const j=await r.json(),rt=j.routes&&j.routes[0];c=rt&&rt.geometry.coordinates;if(rt){dist=rt.distance/1000;dur=rt.duration/60}}
  }catch(e){if(sig&&sig.aborted)throw e}
  let res;
  if(c&&c.length>=2)res={...resample(c,320),exact:true,km:dist,min:dur};
  else{/* courbe douce entre A et B, signalée comme indicative */
    const n=48,mx=(a.lng+b.lng)/2,my=(a.lat+b.lat)/2,dx=b.lng-a.lng,dy=b.lat-a.lat,o=.16;c=[];
    for(let i=0;i<=n;i++){const t=i/n,cx=mx-dy*o,cy=my+dx*o;c.push([(1-t)*(1-t)*a.lng+2*(1-t)*t*cx+t*t*b.lng,(1-t)*(1-t)*a.lat+2*(1-t)*t*cy+t*t*b.lat])}
    res={...resample(c,n),exact:false}}
  if(res.exact)cache.set(k,res);
  return res}

/* ---------- repères : départ (anneau + point, avion pour un aéroport) et arrivée (épingle avec fanion) ---------- */
const PLANE='<path d="M21.500 15.500v-1.800l-7.500-4.700V4.200a2 2 0 0 0-4 0V9l-7.500 4.700v1.800l7.500-2.300v4.600l-2 1.500V21l4-1.100 4 1.100v-1.700l-2-1.500v-4.600z" transform="translate(2 2) scale(.83)" fill="#fff"/>';
function pinA(p){
  const e=document.createElement('div');e.className='lm-m lm-ma';
  e.innerHTML='<div class="lm-pin"><i class="lm-halo"></i><svg viewBox="0 0 30 30" width="30" height="30" aria-hidden="true"><circle cx="15" cy="15" r="13" fill="#fff"/><circle cx="15" cy="15" r="13" fill="none" stroke="'+OCRE+'" stroke-width="2.500"/>'+
   (p&&p.type==='air'?'<circle cx="15" cy="15" r="9.500" fill="'+INK+'"/>'+PLANE.replace('translate(2 2) scale(.83)','translate(8.040 8.300) scale(.58)')+'':'<circle cx="15" cy="15" r="6.500" fill="'+INK+'"/>')+'</svg><em class="lm-t"></em></div>';
  return e}
function pinB(){
  const e=document.createElement('div');e.className='lm-m lm-mb';
  e.innerHTML='<div class="lm-pin"><svg viewBox="0 0 34 44" width="34" height="44" aria-hidden="true"><path d="M17 42.500S3.500 28.500 3.500 17a13.500 13.500 0 0 1 27 0c0 11.500-13.500 25.500-13.500 25.500z" fill="'+ACC+'" stroke="#fff" stroke-width="2.500" stroke-linejoin="round"/><path d="M12.500 10.500v13" stroke="#fff" stroke-width="2.200" stroke-linecap="round"/><path d="M13.500 11.200h9.200l-2.600 3.700 2.600 3.700h-9.200z" fill="'+OCRE+'"/></svg><em class="lm-t"></em></div>';
  return e}

/* fond de carte aux tons du site : papier, sable, routes claires */
function tint(map){
  const st=map.getStyle();if(!st)return;
  const rtl=document.documentElement.lang==='ar';
  const set=(id,k,v)=>{try{map.setPaintProperty(id,k,v)}catch(e){}};
  st.layers.forEach(l=>{const id=l.id;
    if(l.type==='background')set(id,'background-color','#F6EEE1');
    else if(l.type==='fill'){
      if(/water/.test(id))set(id,'fill-color','#D9DFDA');
      else if(/park|wood|grass/.test(id))set(id,'fill-color','#E9E4CC');
      else if(/building/.test(id)){set(id,'fill-color','#EBDFCD');set(id,'fill-opacity',.8)}
      else if(/residential|landuse/.test(id))set(id,'fill-color','#F0E5D3');
      else if(/aeroway/.test(id))set(id,'fill-color','#EDE0CB')}
    else if(l.type==='line'){
      if(/waterway/.test(id))set(id,'line-color','#D2D9D4');
      else if(/motorway.*casing|major.*casing/.test(id))set(id,'line-color','#DCC094');
      else if(/motorway|major/.test(id))set(id,'line-color','#F6DEAE');
      else if(/minor|path|service/.test(id))set(id,'line-color','#FFFDF8');
      else if(/boundary/.test(id))set(id,'line-color','#CDB89B');
      else if(/aeroway/.test(id))set(id,'line-color','#E2D2B8')}
    else if(l.type==='symbol'){set(id,'text-color','#76604E');set(id,'text-halo-color','#F8F1E6');
      /* noms en alphabet latin (sauf en arabe) : pas de double ligne arabe sous le nom */
      if(!rtl&&l.layout&&l.layout['text-field']&&!/shield/.test(id))try{map.setLayoutProperty(id,'text-field',['coalesce',['get','name:latin'],['get','name']])}catch(e){}}
  })}

/* ---------- une carte ---------- */
function mk(opt){
  opt=opt||{};
  const root=document.createElement('div');root.className='lm';root.setAttribute('role','group');root.setAttribute('aria-label','Aperçu du trajet');
  root.innerHTML='<div class="lm-in"><div class="lm-box"><div class="lm-map"></div><div class="lm-bar" aria-hidden="true"></div><div class="lm-chip" role="status" hidden></div></div><p class="lm-msg" role="status" hidden></p><ol class="lm-ab"></ol></div>';
  const $=s=>root.querySelector(s),box=$('.lm-map'),chip=$('.lm-chip'),msg=$('.lm-msg'),ab=$('.lm-ab');
  const S={tok:0,key:'',a:null,b:null,map:null,gl:null,mode:'',raf:0,dot:0,mk:{},ctl:null,vis:true,wait:null,dead:false,loop:0};
  const note=t=>{msg.textContent=t||'';msg.hidden=!t};
  /* A / B sous la carte : c'est aussi ce que lit un lecteur d'écran */
  function list(a,b){
    const row=(c,l,p)=>p?'<li><i class="lm-k lm-k'+c+'" aria-hidden="true"></i><span><small>'+l+'</small><b>'+esc(p.name||'')+'</b></span></li>':'';
    ab.innerHTML=row('a','Départ',a)+row('b','Arrivée',b)}
  function stats(info){
    if(!info||!info.time){chip.hidden=true;return}
    chip.hidden=false;
    chip.innerHTML=(info.est?'<span class="lm-e" title="Estimation">≈</span>':'')+'<b>'+esc(info.time)+'</b><span>'+esc(info.km)+'</span>'+(info.price?'<span class="lm-pr"><em>dès</em> '+esc(info.price)+'</span>':'')}
  function clean(){cancelAnimationFrame(S.raf);cancelAnimationFrame(S.dot);S.loop=0;
    const m=S.map;if(m&&m.getSource&&m.getSource('rt-d')){m.getSource('rt-d').setData(empty());m.getSource('rt-p').setData(empty())}}
  const empty=()=>({type:'FeatureCollection',features:[]});
  const feat=c=>({type:'Feature',geometry:{type:'LineString',coordinates:c}});
  const pt=p=>({type:'Feature',geometry:{type:'Point',coordinates:p}});
  /* ---- carte WebGL ---- */
  function ensure(){
    if(S.wait)return S.wait;
    S.wait=(async()=>{
      if(!webgl()||opt.svg)return null;
      box.replaceChildren();root.classList.remove('lm-svg');
      let gl;try{gl=await load()}catch(e){return null}
      if(S.dead)return null;
      S.gl=gl;
      return await new Promise(res=>{
        let m,done=false;
        const fin=v=>{if(done)return;done=true;clearTimeout(t);res(v)};
        const t=setTimeout(()=>{try{m&&m.remove()}catch(e){}fin(null)},9000);
        try{m=new gl.Map({container:box,style:STYLE,center:[-7.6,31.6],zoom:5,interactive:false,attributionControl:{compact:true},fadeDuration:0,pixelRatio:Math.min(window.devicePixelRatio||1,2),canvasContextAttributes:{antialias:false}})}catch(e){return fin(null)}
        m.once('load',()=>{try{tint(m);
          m.addSource('rt-d',{type:'geojson',data:empty()});m.addSource('rt-p',{type:'geojson',data:empty()});
          const w=(a,b,c)=>['interpolate',['linear'],['zoom'],5,a,10,b,15,c];
          m.addLayer({id:'rt-case',type:'line',source:'rt-d',layout:{'line-cap':'round','line-join':'round'},paint:{'line-color':'#fff','line-width':w(5,9,12)}});
          m.addLayer({id:'rt-line',type:'line',source:'rt-d',layout:{'line-cap':'round','line-join':'round'},paint:{'line-color':ACC,'line-width':w(3,5.500,8)}});
          m.addLayer({id:'rt-halo',type:'circle',source:'rt-p',paint:{'circle-radius':16,'circle-color':OCRE,'circle-opacity':.35,'circle-blur':.4}});
          m.addLayer({id:'rt-dot',type:'circle',source:'rt-p',paint:{'circle-radius':6.500,'circle-color':OCRE,'circle-stroke-color':'#fff','circle-stroke-width':3}});
          const a=box.querySelector('.maplibregl-ctrl-attrib');if(a)a.classList.remove('maplibregl-compact-show');
          fin(m)}catch(e){try{m.remove()}catch(_){}fin(null)}});
        m.on('error',ev=>{if(!done&&ev&&ev.error&&!ev.tile&&!ev.sourceId){try{m.remove()}catch(e){}fin(null)}});
        S.map=m;
        m.on('idle',()=>root.classList.remove('lm-busy'));
      })})();
    S.wait.then(m=>{if(!m){S.map=null;if(webgl())S.wait=null/* on réessaiera au prochain point */}});
    return S.wait}
  function resize(){if(S.map)requestAnimationFrame(()=>{try{S.map.resize()}catch(e){}})}
  /* repères */
  function put(k,p){
    const old=S.mk[k];
    if(!p||!S.map||!S.gl){if(old){old.remove();delete S.mk[k]}return}
    const ll=[p.lng,p.lat];
    if(old&&old._pid===p.lat+','+p.lng){return}
    if(old)old.remove();
    const el=k==='a'?pinA(p):pinB();el.querySelector('.lm-t').textContent=p.name||'';
    const m=new S.gl.Marker({element:el,anchor:k==='a'?'center':'bottom',offset:k==='a'?[0,0]:[0,1.5]}).setLngLat(ll).addTo(S.map);m._pid=p.lat+','+p.lng;S.mk[k]=m}
  function tags(){/* les noms près des repères seulement si la carte est assez large et les repères assez éloignés */
    const m=S.map,A=S.mk.a,B=S.mk.b;let close=false;
    if(m&&A&&B){try{const p=m.project(A.getLngLat()),q=m.project(B.getLngLat());close=Math.hypot(p.x-q.x,p.y-q.y)<190}catch(e){}}
    root.classList.toggle('lm-close',close)}
  const pad=()=>{const w=box.clientWidth||320,h=box.clientHeight||200;return {top:Math.min(86,h*.4),bottom:Math.min(38,h*.17),left:Math.min(54,w*.12),right:Math.min(54,w*.12)}};
  /* ---- tracé animé : le trait se dessine, puis un point le parcourt ---- */
  function draw(res,tok){
    const m=S.map,c=res.c,n=c.length;if(!m)return;
    const cum=[0];for(let i=1;i<n;i++)cum.push(cum[i-1]+hav(c[i-1],c[i]));
    const L=cum[n-1]||1e-6;
    const at=f=>{/* position à la fraction f de la longueur */
      const d=L*f;let j=1;while(j<n-1&&cum[j]<d)j++;const s=(cum[j]-cum[j-1])||1e-9,u=Math.min(1,Math.max(0,(d-cum[j-1])/s));
      return [c[j-1][0]+(c[j][0]-c[j-1][0])*u,c[j-1][1]+(c[j][1]-c[j-1][1])*u,j]};
    const src=m.getSource('rt-d');
    if(still()){src.setData(feat(c));return}
    const T=Math.round(1100+Math.min(1000,res.len*3));
    const t0=performance.now()+420;/* le temps que la caméra s'installe */
    const step=now=>{
      if(tok!==S.tok||S.dead)return;
      const u=Math.min(1,Math.max(0,(now-t0)/T)),f=ease(u);
      if(u>0){const p=at(f),pts=c.slice(0,p[2]);pts.push([p[0],p[1]]);src.setData(feat(pts.length>1?pts:[pts[0],pts[0]]))}
      if(u<1){S.raf=requestAnimationFrame(step)}else{src.setData(feat(c));S.loop=0;runner(res,at,tok)}};
    S.raf=requestAnimationFrame(step)}
  /* le point qui parcourt le trajet : quelques passages, seulement si la carte est visible */
  function runner(res,at,tok){
    const dsrc=S.map&&S.map.getSource('rt-p');if(!dsrc)return;
    const T=Math.round(2600+Math.min(1800,res.len*8));let t0=performance.now()+600;
    const step=now=>{
      if(tok!==S.tok||S.dead)return;
      if(!S.vis||document.hidden){S.dot=requestAnimationFrame(step);t0+=16;return}
      const u=(now-t0)/(T+1400);
      if(u<0){S.dot=requestAnimationFrame(step);return}
      if(u<T/(T+1400)){const p=at(ease(u*(T+1400)/T));dsrc.setData(pt([p[0],p[1]]))}
      else dsrc.setData(empty());
      if(u>=1){if(++S.loop>=3){dsrc.setData(empty());return}t0=now+500}
      S.dot=requestAnimationFrame(step)};
    S.dot=requestAnimationFrame(step)}
  /* ---- schéma SVG de secours (sans WebGL, sans réseau, tuiles trop lentes) ---- */
  function svg(a,b,res){
    root.classList.add('lm-svg');
    const W=420,H=240,P=46,c=res.c;
    let x0=Infinity,x1=-Infinity,y0=Infinity,y1=-Infinity;const my=l=>Math.log(Math.tan(Math.PI/4+l*Math.PI/360));
    c.forEach(([x,y])=>{const Y=my(y);x0=Math.min(x0,x);x1=Math.max(x1,x);y0=Math.min(y0,Y);y1=Math.max(y1,Y)});
    const sx=(x1-x0)*Math.PI/180||1e-4,sy=(y1-y0)||1e-4,k=Math.min((W-2*P)/sx,(H-2*P)/sy),ox=(W-sx*k)/2,oy=(H-sy*k)/2;
    const pr=([x,y])=>[ox+(x-x0)*Math.PI/180*k,H-oy-(my(y)-y0)*k];
    const d=c.map((p,i)=>(i?'L':'M')+pr(p).map(v=>v.toFixed(1)).join(' ')).join('');
    const A=pr(c[0]),B=pr(c[c.length-1]);
    box.innerHTML='<svg viewBox="0 0 '+W+' '+H+'" preserveAspectRatio="xMidYMid meet" aria-hidden="true"><defs><pattern id="lmg" width="26" height="26" patternUnits="userSpaceOnUse"><path d="M26 0H0v26" fill="none" stroke="#EADFCC" stroke-width="1"/></pattern></defs><rect width="100%" height="100%" fill="#F6EEE1"/><rect width="100%" height="100%" fill="url(#lmg)"/>'+
     '<path d="'+d+'" fill="none" stroke="#fff" stroke-width="10" stroke-linecap="round" stroke-linejoin="round"/><path class="lm-sd" pathLength="1" d="'+d+'" fill="none" stroke="'+ACC+'" stroke-width="5.500" stroke-linecap="round" stroke-linejoin="round"'+(res.exact?'':' stroke-dasharray="1 .02"')+'/>'+
     '<circle cx="'+A[0].toFixed(1)+'" cy="'+A[1].toFixed(1)+'" r="11" fill="#fff" stroke="'+OCRE+'" stroke-width="3"/><circle cx="'+A[0].toFixed(1)+'" cy="'+A[1].toFixed(1)+'" r="5.500" fill="'+INK+'"/>'+
     '<path transform="translate('+(B[0]-14).toFixed(1)+' '+(B[1]-37).toFixed(1)+')" d="M14 36S2.500 24 2.500 14.500a11.500 11.500 0 0 1 23 0C25.500 24 14 36 14 36z" fill="'+ACC+'" stroke="#fff" stroke-width="2.500"/><path transform="translate('+(B[0]-14).toFixed(1)+' '+(B[1]-37).toFixed(1)+')" d="M10.500 9v11M11.500 9.700h8l-2.200 3.100 2.200 3.100h-8z" fill="'+OCRE+'" stroke="#fff" stroke-width="1.600" stroke-linejoin="round"/></svg>'}
  /* ---- orchestration ---- */
  async function show(a,b,info){
    const tok=++S.tok;S.ctl&&S.ctl.abort();S.ctl=null;
    if(!a&&!b){clean();put('a',null);put('b',null);root.classList.remove('on','lm-busy');note('');return}
    root.classList.add('on','lm-busy');
    const map=await ensure();
    if(tok!==S.tok)return;
    S.mode=map?'gl':'svg';
    root.classList.toggle('lm-nomap',!map&&!(a&&b));
    if(!map&&!(a&&b)){note('');return}
    if(!(a&&b)){/* un seul point : on le montre et on centre dessus */
      clean();note('');
      if(map){put('a',a);put('b',b);const p=a||b;root.classList.remove('lm-close');
        map.easeTo({center:[p.lng,p.lat],zoom:13.600,duration:still()||!S.shown?0:900,essential:false});S.shown=true}
      return}
    note('Calcul du tracé…');
    const ctl=new AbortController();S.ctl=ctl;
    let res;try{res=await line(a,b,ctl.signal)}catch(e){return}
    if(tok!==S.tok)return;
    note(res.exact?'':'Tracé indicatif, la distance reste calculée par la route.');
    if(S.mode==='svg'||!map){svg(a,b,res);root.classList.remove('lm-busy');return}
    clean();
    put('a',a);put('b',b);
    const bounds=res.c.reduce((bb,p)=>bb.extend(p),new S.gl.LngLatBounds(res.c[0],res.c[0]));
    const dur=still()||!S.shown?0:1000;S.shown=true;
    try{map.fitBounds(bounds,{padding:pad(),maxZoom:15,duration:dur})}catch(e){}
    const after=()=>tags();map.once('moveend',after);if(!dur)after();
    draw(res,tok);
    setTimeout(()=>root.classList.remove('lm-busy'),7000)}
  const I={root,
    set(a,b,info){
      a=ok(a)?a:null;b=ok(b)?b:null;
      stats(info);list(a,b);
      const key=(a?a.lat+','+a.lng:'')+'>'+(b?b.lat+','+b.lng:'');
      if(key===S.key&&S.mode)return;
      S.key=key;S.a=a;S.b=b;
      /* le nom d'un lieu peut changer sans que le point bouge */
      show(a,b,info)},
    resize,
    kill(){I.dead=true;S.dead=true;S.tok++;cancelAnimationFrame(S.raf);cancelAnimationFrame(S.dot);try{S.map&&S.map.remove()}catch(e){}if(S.io)S.io.disconnect();if(S.ro)S.ro.disconnect()}};
  try{S.io=new IntersectionObserver(es=>{S.vis=es.some(e=>e.isIntersecting)},{threshold:.05});S.io.observe(root)}catch(e){}
  try{S.ro=new ResizeObserver(()=>{root.classList.toggle('lm-wide',root.clientWidth>=560);resize();tags()});S.ro.observe(root)}catch(e){}
  return I}

/* ---------- API ---------- */
let single=null;
/* la carte du formulaire : une seule, qu'on replace dans le nouvel emplacement quand la page se redessine */
function live(slot){
  if(!single||single.dead)single=mk();
  if(single.root.parentNode!==slot)slot.replaceChildren(single.root);
  single.resize();return single}
function mount(el,a,b,info){
  if(!el||!ok(a)||!ok(b))return;
  const m=mk();el.replaceChildren(m.root);m.set(a,b,info);
  const w=new MutationObserver(()=>{if(!el.isConnected){m.kill();w.disconnect()}});w.observe(document.body,{childList:true,subtree:true})}
/* un seul lieu (point de rendez-vous) */
function pin(el,p){
  if(!el||!ok(p))return;
  const m=mk();el.replaceChildren(m.root);m.set(p,null);
  const w=new MutationObserver(()=>{if(!el.isConnected){m.kill();w.disconnect()}});w.observe(document.body,{childList:true,subtree:true})}
/* précharge MapLibre dès que le visiteur touche au formulaire : la carte est prête quand il choisit le départ */
function warm(){if(webgl())load().catch(()=>{})}
/* drive/lib/tint/webgl : la carte des logements (stays-map.js) réutilise le même calcul de route, le même MapLibre et les mêmes couleurs */
window.Route={pin,mount,live,warm,drive:line,lib:load,tint,webgl,hav};
})();
