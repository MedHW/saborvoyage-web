/* Carte des logements (page d'accueil, section « Séjourner »).
   Un repère par résidence, au prix « dès … ». Au toucher : fiche (panneau à droite sur ordinateur, feuille en bas sur mobile)
   avec les trajets vers l'aéroport, le centre-ville, la gare et la gare routière. Un trajet touché se dessine sur la carte.
   - Position : doc `acc` → geo:{lat,lng,url} (Admin > Logements > repère « Position Google Maps »).
     Sans position exacte, on utilise le repère approximatif de la base des lieux (loc.js, type « sabor ») ; sans rien, pas de repère.
   - Fond de carte : OpenFreeMap + couleurs du site (comme les cartes de transferts). Pour changer de fond (carte axonométrique de
     Marrakech), StaysMap.base.style = 'url du style' et/ou StaysMap.use(fn) : fn(map, maplibregl) est appelé quand la carte est prête.
   - Une seule carte pour toute la page : quand le site se redessine (données du serveur), on la replace dans le nouvel emplacement. */
(()=>{
const R=window.Route,K=window.K;
if(!R||!K)return;
const ACC='#B4532A',INK='#2A1610',OCRE='#EDB74A';
const esc=K.esc;
const PRE=(location.pathname.match(/^\/(en|es|ar)(?=\/|$)/)||[''])[0],U=p=>PRE+'/'+p;
const lang=()=>document.documentElement.lang||'fr';
const AR=()=>lang()==='ar';
const nz=s=>String(s||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim();
const still=()=>{try{return matchMedia('(prefers-reduced-motion: reduce)').matches}catch(e){return false}};
const mobile=()=>matchMedia('(max-width:720px)').matches;
const okp=p=>p&&isFinite(p.lat)&&isFinite(p.lng)&&Math.abs(+p.lat)<=90&&Math.abs(+p.lng)<=180;

const base={style:'https://tiles.openfreemap.org/styles/positron',tint:true};
const hooks=[];

/* position de chaque résidence : exacte (admin) ou approximative (base des lieux) */
const FALL={majorelle:'sv-majorelle',coralia:'sv-coralia',luxury:'sv-luxury',villa:'sv-targa',cycas:'sv-targa',dar:'sv-dar'};
function where(r){
  const g=r.geo;
  if(g&&okp(g)&&(+g.lat||+g.lng))return {lat:+g.lat,lng:+g.lng,exact:true};
  const l=window.Loc&&Loc.get&&Loc.get(FALL[r.id]);
  return l&&okp(l)?{lat:l.lat,lng:l.lng,exact:false}:null}

/* repères proches : l'aéroport, le centre-ville, la gare et la gare routière les plus proches (moins de 120 km) */
const KINDS=[
  {k:'air',n:'Aéroport',f:l=>l.type==='air',ic:'<path d="M21.500 15.500v-1.800l-7.500-4.700V4.200a2 2 0 0 0-4 0V9l-7.500 4.700v1.800l7.500-2.300v4.600l-2 1.500V21l4-1.100 4 1.100v-1.700l-2-1.500v-4.600z"/>'},
  {k:'centre',n:'Centre-ville',f:l=>l.type==='zone'&&(/-centre$/.test(l.id)||/^(meknes|tetouan)$/.test(l.id)),ic:'<path d="M4 21V9l5-3v15M9 21V4l6 3v14M15 21v-9l5 2v7M3 21h18M12 9v.01M12 13v.01M12 17v.01"/>'},
  {k:'train',n:'Gare',f:l=>l.type==='rail'&&!/routi[eè]re|ctm/i.test(l.name),ic:'<rect x="5" y="3" width="14" height="14" rx="3"/><path d="M5 11h14M9 21l2-4M15 21l-2-4M9 7v.01M15 7v.01"/>'},
  {k:'bus',n:'Gare routière',f:l=>l.type==='rail'&&/routi[eè]re|ctm/i.test(l.name),ic:'<rect x="4" y="4" width="16" height="13" rx="2.500"/><path d="M4 11h16M7 20v-3M17 20v-3M8 14v.01M16 14v.01"/>'}
];
function spots(p){
  const L=window.Loc&&Loc.list?Loc.list():[];
  return KINDS.map(K0=>{
    let best=null,bd=1e9;
    L.forEach(l=>{if(!K0.f(l))return;const d=R.hav([p.lng,p.lat],[l.lng,l.lat]);if(d<bd){bd=d;best=l}});
    return best&&bd<120?{...K0,to:{lat:best.lat,lng:best.lng,name:best.name},d:bd}:null}).filter(Boolean)}

/* durée et distance : par la route si le service répond, sinon estimation (≈) à vol d'oiseau majorée */
function guess(a,b){const k=R.hav([a.lng,a.lat],[b.lng,b.lat])*1.35;return {km:k,min:Math.max(2,Math.round(k<25?k/28*60+3:k/65*60+5)),est:true}}
const memo=new Map();
function drive(a,b){
  const key=[a.lat,a.lng,b.lat,b.lng].map(x=>(+x).toFixed(5)).join(',');
  if(memo.has(key))return memo.get(key);
  const p=R.drive(a,b).then(r=>r&&r.exact&&r.km!=null?{km:r.km,min:Math.max(1,Math.round(r.min)),est:false,line:r}:{...guess(a,b),line:r}).catch(()=>guess(a,b));
  memo.set(key,p);return p}

const num=(n,d)=>{try{return n.toLocaleString(AR()?'ar-MA-u-nu-latn':lang(),{maximumFractionDigits:d})}catch(e){return String(n)}};
const fmtT=m=>m>=60?Math.floor(m/60)+(AR()?' س ':' h ')+String(m%60).padStart(2,'0'):m+(AR()?' د':' min');
const fmtK=k=>num(k<10?Math.round(k*10)/10:Math.round(k),1)+(AR()?' كم':' km');

/* ---------- état ---------- */
const S={root:null,box:null,panel:null,map:null,gl:null,wait:null,items:[],sel:null,pins:{},poi:null,route:null,sig:'',tok:0,io:null};

function items(){
  const out=[];
  (window.SV.acc||[]).forEach(r=>{const p=where(r);if(p)out.push({r,p,city:String(r.loc||'').split(',')[0].trim()||'Maroc'})});
  /* deux résidences au même endroit : le second repère est décalé sur l'écran (pas sur la carte) pour rester touchable */
  const seen={};
  out.forEach(it=>{const k=it.p.lat.toFixed(4)+','+it.p.lng.toFixed(4);const n=seen[k]=(seen[k]||0)+1;
    it.v={lat:it.p.lat,lng:it.p.lng};it.off=[(n-1)*66,0]});
  return out}
/* villes : une pastille par ville (à partir de deux), la ville qui compte le plus de logements s'affiche d'abord */
function cities(){
  const m=new Map();S.items.forEach(it=>m.set(it.city,(m.get(it.city)||0)+1));
  return [...m].sort((a,b)=>b[1]-a[1]).map(x=>x[0])}

const PIN_I='<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';

function shell(){
  const root=document.createElement('div');root.className='sm-wrap';
  root.innerHTML='<p class="sm-cap">Touchez un repère pour voir le logement et les trajets vers l\'aéroport, le centre-ville et les gares.</p>'+
   '<div class="sm-cities" role="group" aria-label="Villes" hidden></div><div class="sm" role="region" aria-label="Carte des logements"><div class="sm-map"></div><aside class="sm-panel" aria-live="polite" aria-hidden="true"></aside></div>';
  S.root=root;S.ch=root.querySelector('.sm-cities');S.box=root.querySelector('.sm-map');S.panel=root.querySelector('.sm-panel');S.sm=root.querySelector('.sm');
  S.ch.addEventListener('click',e=>{const b=e.target.closest('[data-city]');if(!b)return;S.city=b.dataset.city;chips();if(S.sel)close();else overview(700)});
  S.panel.addEventListener('click',e=>{
    const x=e.target.closest('[data-x]');if(x){close();return}
    const s=e.target.closest('[data-spot]');if(s){toggleSpot(+s.dataset.spot)}});
  root.addEventListener('keydown',e=>{if(e.key==='Escape'&&S.sel)close()});
  try{S.io=new IntersectionObserver(es=>{if(es.some(e=>e.isIntersecting)){S.io.disconnect();ensure().then(draw)}},{rootMargin:'300px'});S.io.observe(root)}catch(e){ensure().then(draw)}
}

async function ensure(){
  if(S.wait)return S.wait;
  S.wait=(async()=>{
    if(!R.webgl())return null;
    let gl;try{gl=await R.lib()}catch(e){return null}
    S.gl=gl;
    return await new Promise(res=>{
      let m,done=false;const fin=v=>{if(done)return;done=true;clearTimeout(t);res(v)};
      const t=setTimeout(()=>{try{m&&m.remove()}catch(e){}fin(null)},10000);
      const L={fr:['Utilisez Ctrl + molette pour zoomer','Utilisez ⌘ + molette pour zoomer','Utilisez deux doigts pour déplacer la carte'],
               en:['Use Ctrl + scroll to zoom','Use ⌘ + scroll to zoom','Use two fingers to move the map'],
               es:['Usa Ctrl + rueda para hacer zoom','Usa ⌘ + rueda para hacer zoom','Usa dos dedos para mover el mapa'],
               ar:['استخدموا Ctrl مع العجلة للتكبير','استخدموا ⌘ مع العجلة للتكبير','استخدموا إصبعين لتحريك الخريطة']}[lang()]||[];
      try{m=new gl.Map({container:S.box,style:base.style,center:[-7.99,31.63],zoom:11,attributionControl:{compact:true},cooperativeGestures:true,fadeDuration:0,dragRotate:false,pitchWithRotate:false,
        pixelRatio:Math.min(window.devicePixelRatio||1,2),canvasContextAttributes:{antialias:false},
        locale:{'CooperativeGesturesHandler.WindowsHelpText':L[0],'CooperativeGesturesHandler.MacHelpText':L[1],'CooperativeGesturesHandler.MobileHelpText':L[2],'NavigationControl.ZoomIn':'+','NavigationControl.ZoomOut':'−'}})}catch(e){return fin(null)}
      m.touchZoomRotate.disableRotation();
      m.addControl(new gl.NavigationControl({showCompass:false}),'top-left');
      m.once('load',()=>{try{
        if(base.tint)R.tint(m);
        m.addSource('sm-r',{type:'geojson',data:{type:'FeatureCollection',features:[]}});
        const w=(a,b,c)=>['interpolate',['linear'],['zoom'],5,a,10,b,15,c];
        m.addLayer({id:'sm-case',type:'line',source:'sm-r',layout:{'line-cap':'round','line-join':'round'},paint:{'line-color':'#fff','line-width':w(5,9,12)}});
        m.addLayer({id:'sm-line',type:'line',source:'sm-r',layout:{'line-cap':'round','line-join':'round'},paint:{'line-color':ACC,'line-width':w(3,5.500,8)}});
        const a=S.box.querySelector('.maplibregl-ctrl-attrib');if(a)a.classList.remove('maplibregl-compact-show');
        hooks.forEach(f=>{try{f(m,gl)}catch(e){}});
        fin(m)}catch(e){try{m.remove()}catch(_){}fin(null)}});
      m.on('error',ev=>{if(!done&&ev&&ev.error&&!ev.tile&&!ev.sourceId){try{m.remove()}catch(e){}fin(null)}});
      m.on('zoom',far);
      S.map=m;
    })})();
  S.wait.then(m=>{if(!m){S.map=null;S.root.style.display='none'}});
  return S.wait}

/* repères sur la carte */
function pin(it){
  const b=document.createElement('button');b.type='button';b.className='sm-pin';
  const from=it.r.from?K.money(it.r.from):'';
  b.setAttribute('aria-label',it.r.name+(from?' · '+from:''));
  b.innerHTML='<span class="sm-chip">'+(from?'<small>dès</small> '+esc(from):esc(it.r.name))+'</span><i class="sm-tip" aria-hidden="true"></i>';
  b.addEventListener('click',e=>{e.stopPropagation();pick(it.r.id)});
  return b}
function draw(m){
  m=m||S.map;if(!m||!S.gl)return;
  Object.values(S.pins).forEach(p=>p.remove());S.pins={};
  S.items.forEach(it=>{const mk=new S.gl.Marker({element:pin(it),anchor:'bottom',offset:it.off}).setLngLat([it.v.lng,it.v.lat]).addTo(m);S.pins[it.r.id]=mk});
  chips();paint();far();
  if(!S.sel)overview(0)}
function paint(){Object.entries(S.pins).forEach(([id,mk])=>{const on=id===S.sel;mk.getElement().classList.toggle('on',on);mk.getElement().style.zIndex=on?5:1})}
const pad=()=>{
  const W=S.sm.clientWidth||320,H=S.sm.clientHeight||420;
  const p=mobile()?{top:56,left:36,right:36,bottom:S.sel?Math.min(S.panel.offsetHeight||H*.5,H*.55)+54:56}:{top:56,left:56,bottom:56,right:S.sel?(S.panel.offsetWidth||336)+44:56};
  /* jamais plus de rembourrage que de carte : sinon MapLibre refuse d'ajuster */
  if(p.top+p.bottom>H-80){const k=(H-80)/(p.top+p.bottom);p.top*=k;p.bottom*=k}
  if(p.left+p.right>W-80){const k=(W-80)/(p.left+p.right);p.left*=k;p.right*=k}
  return p};
function chips(){
  const c=cities();if(!S.city||!c.includes(S.city))S.city=c[0];
  S.ch.hidden=c.length<2;
  S.ch.innerHTML=c.length<2?'':c.map(x=>'<button type="button" data-city="'+esc(x)+'" aria-pressed="'+(x===S.city)+'">'+esc(x)+' <small>'+S.items.filter(i=>i.city===x).length+'</small></button>').join('')}
function overview(dur){
  const m=S.map;if(!m||!S.items.length)return;
  const L=S.items.filter(i=>i.city===S.city),A=L.length?L:S.items;
  const b=new S.gl.LngLatBounds();A.forEach(it=>b.extend([it.v.lng,it.v.lat]));
  if(A.length===1){m.easeTo({center:[A[0].v.lng,A[0].v.lat],zoom:13.500,duration:dur||0,offset:[(pad().left-pad().right)/2,(pad().top-pad().bottom)/2]});return}
  m.fitBounds(b,{padding:pad(),maxZoom:13.500,duration:still()?0:dur==null?800:dur})}
const far=()=>{if(S.map&&S.sm)S.sm.classList.toggle('sm-far',S.map.getZoom()<10.800)};

/* ---------- sélection ---------- */
const route=c=>{const m=S.map;if(!m||!m.getSource('sm-r'))return;m.getSource('sm-r').setData(c?{type:'FeatureCollection',features:[{type:'Feature',geometry:{type:'LineString',coordinates:c}}]}:{type:'FeatureCollection',features:[]})};
function poiOff(){if(S.poi){S.poi.remove();S.poi=null}route(null);S.route=null}
function pick(id){
  const it=S.items.find(x=>x.r.id===id);if(!it)return;
  poiOff();S.sel=id;S.city=it.city;chips();S.sp=spots(it.p);S.on=-1;
  S.sm.classList.add('open');document.body.classList.add('sm-open');S.panel.setAttribute('aria-hidden','false');paint();panel(it);
  /* mobile : la carte entière doit tenir au-dessus de la barre du bas, sinon la fiche passe dessous */
  if(mobile()){const r=S.sm.getBoundingClientRect(),h=innerHeight;if(r.bottom>h-92||r.top<70)scrollBy({top:r.bottom-(h-96),behavior:still()?'auto':'smooth'})}
  const m=S.map;if(m){const c=[it.v.lng,it.v.lat],q=pad();
    /* le logement se place à gauche (ordinateur) ou en haut (mobile), à côté de la fiche */
    m.easeTo({center:c,zoom:Math.max(m.getZoom(),13),offset:[(q.left-q.right)/2,(q.top-q.bottom)/2],duration:still()?0:700})}
  /* temps et distances, en parallèle */
  S.sp.forEach((s,i)=>drive(it.p,s.to).then(v=>{if(S.sel!==id)return;s.v=v;const el=S.panel.querySelector('[data-spot="'+i+'"] .sm-t');if(el)el.innerHTML=tm(v)}))}
function close(){
  poiOff();S.sel=null;S.sm.classList.remove('open');document.body.classList.remove('sm-open');S.panel.setAttribute('aria-hidden','true');paint();
  const m=S.map;if(m)overview(600)}
const tm=v=>'<b translate="no">'+fmtT(v.min)+'</b><span translate="no">'+(v.est?'≈ ':'')+fmtK(v.km)+'</span>';
function panel(it){
  const r=it.r,from=r.from?K.money(r.from):'';
  S.panel.innerHTML='<button type="button" class="sm-x" data-x aria-label="Fermer"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>'+
   '<a class="sm-ph" href="'+esc(U('logement/'+r.id))+'">'+(r.cover?'<img src="'+esc(K.img(r.cover))+'" alt="'+esc(r.name)+'" loading="lazy">':'')+'</a>'+
   '<div class="sm-bd"><h3>'+esc(r.name)+'</h3><p class="sm-loc">'+esc(r.loc||'Maroc')+'</p>'+
   (from?'<p class="sm-pr">dès <b>'+esc(from)+'</b> / nuit</p>':'')+
   '<a class="btn sm-go" href="'+esc(U('logement/'+r.id))+'">Voir le logement</a>'+
   (S.sp.length?'<h4>Trajets depuis le logement</h4><ul class="sm-sp">'+S.sp.map((s,i)=>'<li><button type="button" data-spot="'+i+'" aria-pressed="false"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'+s.ic+'</svg><span class="sm-n"><b>'+s.n+'</b><small>'+esc(s.to.name)+'</small></span><span class="sm-t" translate="no"><i class="sm-w" aria-hidden="true"></i></span></button></li>').join('')+'</ul><p class="sm-hint">Touchez un trajet pour le voir sur la carte.</p>':'')+
   (it.p.exact===false?'':'')+'</div>';
  S.panel.scrollTop=0}
async function toggleSpot(i){
  const it=S.items.find(x=>x.r.id===S.sel),s=S.sp&&S.sp[i];if(!it||!s)return;
  const btns=S.panel.querySelectorAll('[data-spot]');
  if(S.on===i){S.on=-1;btns.forEach(b=>b.setAttribute('aria-pressed','false'));poiOff();S.root.classList.remove('sm-route');pick(it.r.id);return}
  const id=S.sel;poiOff();S.on=i;btns.forEach((b,k)=>b.setAttribute('aria-pressed',String(k===i)));
  const v=await drive(it.p,s.to);if(S.sel!==id||S.on!==i)return;
  const m=S.map;if(!m)return;
  const c=v.line&&v.line.c&&v.line.c.length>1?v.line.c:[[it.v.lng,it.v.lat],[s.to.lng,s.to.lat]];
  route(c);
  const el=document.createElement('div');el.className='sm-poi';el.innerHTML='<span>'+esc(s.n)+'</span>';
  S.poi=new S.gl.Marker({element:el,anchor:'center'}).setLngLat([s.to.lng,s.to.lat]).addTo(m);
  const b=c.reduce((bb,p)=>bb.extend(p),new S.gl.LngLatBounds(c[0],c[0]));
  m.fitBounds(b,{padding:pad(),maxZoom:15,duration:still()?0:800})}

/* ---------- API ---------- */
function mount(slot){
  if(!slot||!window.SV)return;
  const list=items();
  if(!list.length){slot.replaceChildren();return}   // aucune position connue : pas de carte
  const sig=JSON.stringify(list.map(i=>[i.r.id,i.r.name,i.r.from,i.r.cover,i.v.lat,i.v.lng]));
  if(!S.root)shell();
  if(S.root.parentNode!==slot)slot.replaceChildren(S.root);
  if(sig!==S.sig){
    const was=S.sel;S.sig=sig;S.items=list;
    if(was&&!list.some(i=>i.r.id===was)){S.sel=null;S.sm.classList.remove('open')}
    if(S.map)draw();
    else if(S.wait&&!S.map){/* WebGL absent : rien à dessiner */}
    if(S.sel&&S.map){const it=list.find(i=>i.r.id===S.sel);if(it)panel(it)}
  }
  if(S.map)requestAnimationFrame(()=>{try{S.map.resize()}catch(e){}})}
window.StaysMap={mount,base,use:f=>hooks.push(f),spots,where};
})();
