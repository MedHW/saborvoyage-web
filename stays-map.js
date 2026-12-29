/* Carte des logements (page d'accueil, section « Séjourner »).
   Un repère par résidence, au prix « dès … ». Au toucher : fiche (panneau à droite sur ordinateur, feuille en bas sur mobile)
   avec les trajets vers l'aéroport, le centre-ville, la gare et la gare routière. Un trajet touché se dessine sur la carte,
   par les vraies rues (stays-ways.js) ; faute de tracé réel, on ne dessine rien plutôt qu'une ligne inventée.
   Deux vues, une seule visible à la fois, avec un fondu entre les deux :
   - « axo »  : Marrakech, carte axonométrique dessinée (img/axo). Elle s'affiche dans MapLibre avec un repère fictif : axo(lat,lng) donne le
     pixel de l'image 22016×9216, ll(x,y) le place dans le monde MapLibre (le carré de la pyramide occupe un seizième du monde).
   - « plan » : fond OpenFreeMap aux couleurs du site, pour les autres villes et pour ce qui sort du cadre du dessin.
   Une résidence de Marrakech hors du cadre est signalée au bord de la carte, dans sa direction ; la toucher ouvre le plan.
   Position : doc `acc` → geo:{lat,lng,url} (Admin > Logements). Sans position exacte, repère approximatif, et la fiche le dit.
   Une seule carte pour toute la page : quand le site se redessine (données du serveur), on la replace dans le nouvel emplacement. */
(()=>{
const R=window.Route,K=window.K;
if(!R||!K)return;
const ACC='#B4532A',PAPER='#E9DABE',INK='#241B16';
const esc=K.esc;
const PRE=(location.pathname.match(/^\/(en|es|ar|de|ru|zh|ja|ko)(?=\/|$)/)||[''])[0],U=p=>PRE+'/'+p;
const lang=()=>document.documentElement.lang||'fr';
const AR=()=>lang()==='ar';
const still=()=>{try{return matchMedia('(prefers-reduced-motion: reduce)').matches}catch(e){return false}};
const ms=d=>still()?0:d;
const phone=()=>matchMedia('(max-width:720px)').matches;
/* carte étroite (téléphone, ou demi-largeur à côté de la liste des logements) : la fiche monte du bas au lieu de s'ouvrir sur le côté */
const mobile=()=>S.root&&S.root.clientWidth?S.root.clientWidth<=720:phone();
const okp=p=>p&&p.lat!=null&&p.lng!=null&&isFinite(p.lat)&&isFinite(p.lng)&&Math.abs(+p.lat)<=90&&Math.abs(+p.lng)<=180;
const soft=t=>t<.5?4*t*t*t:1-Math.pow(-2*t+2,3)/2;
const HOME={lat:31.629,lng:-7.99};/* Marrakech */

const base={style:'https://tiles.openfreemap.org/styles/positron',axo:(window.SV_IMG||'')+'img/axo/',rev:'6',lv:[8,9]}/* rev : à augmenter quand le dessin change, sinon les navigateurs gardent l'ancien ; lv : niveau de tuiles le plus fin du dessin entier, puis du centre (0 : aucun) */;

/* position de chaque résidence : exacte (admin) ou approximative (base des lieux, quartier publié) */
/* ok : position donnée par l'agence (lien Google Maps), donc exacte ; elle cède devant celle saisie dans l'admin */
const FALL={majorelle:{lat:31.6371109,lng:-8.0028041,ok:true},coralia:{lat:31.581613,lng:-7.993174,ok:true},luxury:{lat:31.5959961,lng:-8.0078606,ok:true},villa:{lat:31.676872,lng:-8.052919,ok:true},dar:{lat:35.4049171,lng:-5.0589431,ok:true},
  cycas:{lat:31.5546738,lng:-7.9784015,ok:true},'prestigia-luxury-golf-pool-view-residenc':{lat:31.5959961,lng:-8.0078606,ok:true},'palm-glof-villa-4ch-piscine-privee':'mk-ourika-rd'};
function where(r){
  const g=r.geo;
  if(okp(g)&&(+g.lat||+g.lng))return {lat:+g.lat,lng:+g.lng,exact:true};
  const f=FALL[r.id],l=typeof f==='string'?window.Loc&&Loc.get&&Loc.get(f):f;
  return okp(l)?{lat:+l.lat,lng:+l.lng,exact:!!l.ok}:null}

/* repères proches : l'aéroport, le centre-ville, la gare et la gare routière les plus proches (moins de 120 km) */
const KINDS=[
  {k:'air',n:'Aéroport',f:l=>l.type==='air',ic:'<path d="M21.500 15.500v-1.800l-7.500-4.700V4.200a2 2 0 0 0-4 0V9l-7.500 4.700v1.800l7.500-2.300v4.600l-2 1.500V21l4-1.100 4 1.100v-1.700l-2-1.500v-4.600z"/>'},
  {k:'centre',n:'Centre-ville',f:l=>l.type==='zone'&&(/-centre$/.test(l.id)||/^(meknes|tetouan)$/.test(l.id)),ic:'<path d="M4 21V9l5-3v15M9 21V4l6 3v14M15 21v-9l5 2v7M3 21h18M12 9v.01M12 13v.01M12 17v.01"/>'},
  {k:'train',n:'Gare',f:l=>l.type==='rail'&&!/routi[eè]re|ctm/i.test(l.name),ic:'<rect x="5" y="3" width="14" height="14" rx="3"/><path d="M5 11h14M9 21l2-4M15 21l-2-4M9 7v.01M15 7v.01"/>'},
  {k:'bus',n:'Gare routière',f:l=>l.type==='rail'&&/routi[eè]re|ctm/i.test(l.name),ic:'<rect x="4" y="4" width="16" height="13" rx="2.500"/><path d="M4 11h16M7 20v-3M17 20v-3M8 14v.01M16 14v.01"/>'}
];
/* position précise (OpenStreetMap) de l'arrivée, quand celle de la base des lieux est trop approximative pour être dessinée */
const FINE={rak:[31.60204,-8.02686],'mk-centre':[31.62583,-7.98892,'Place Jemaa el-Fna, Médina'],'mk-gare':[31.63043,-8.01767],'mk-ctm':[31.62979,-8.01898]};
function spots(p){
  const L=window.Loc&&Loc.list?Loc.list():[];
  return KINDS.map(K0=>{
    let best=null,bd=1e9;
    L.forEach(l=>{if(!K0.f(l)||!okp(l))return;const d=R.hav([p.lng,p.lat],[l.lng,l.lat]);if(d<bd){bd=d;best=l}});
    if(!best||bd>=120)return null;
    const f=FINE[best.id];
    return {...K0,to:f?{lat:f[0],lng:f[1],name:f[2]||best.name}:{lat:best.lat,lng:best.lng,name:best.name}}}).filter(Boolean)}

/* durée et distance : par les rues d'OpenStreetMap, calculées ici même ; hors des zones couvertes, par le service de routes ;
   sans l'un ni l'autre, estimation (≈) à vol d'oiseau majorée, et alors aucun tracé */
function guess(a,b){const k=R.hav([a.lng,a.lat],[b.lng,b.lat])*1.35;return {km:k,min:Math.max(2,Math.round(k<25?k/28*60+3:k/65*60+5)),est:true}}
const memo=new Map();
function drive(a,b){
  const key=[a.lat,a.lng,b.lat,b.lng].map(x=>(+x).toFixed(5)).join(',');
  if(memo.has(key))return memo.get(key);
  const W=window.StaysWays,real=r=>({km:r.km,min:Math.max(1,Math.round(r.min)),est:false,c:r.c});
  const p=Promise.resolve(W?W.find(a,b):null).catch(()=>null).then(r=>r&&r.c.length>1?real(r):R.drive(a,b).then(r=>r&&r.exact&&r.km!=null?real(r):guess(a,b))).catch(()=>guess(a,b));
  memo.set(key,p);return p}

const num=(n,d)=>{try{return n.toLocaleString(AR()?'ar-MA-u-nu-latn':lang(),{maximumFractionDigits:d})}catch(e){return String(n)}};
const fmtT=m=>m>=60?Math.floor(m/60)+(AR()?' س ':' h ')+String(m%60).padStart(2,'0'):m+(AR()?' د':' min');
const fmtK=k=>num(k<10?Math.round(k*10)/10:Math.round(k),1)+(AR()?' كم':' km');

/* ---------- projection de la carte dessinée ---------- */
/* W,H : cadre du dessin ; X,Y : décalage du cadre par rapport au dessin d'origine 8192×4608 ; SQ : côté du carré (512×2^n) de la pyramide de tuiles */
const AX={W:22016,H:9216,X:4608,Y:2048,SQ:32768,lat0:31.629,lon0:-8,S:.9752380952380952,OFF:350,R:6378137};
function axo(lat,lng){
  const q=Math.PI/180,my=l=>AX.R*Math.log(Math.tan(Math.PI/4+l*q/2)),k=Math.cos(AX.lat0*q);
  const E=AX.R*(lng-AX.lon0)*q*k,N=(my(lat)-my(AX.lat0))*k;
  return [4096+AX.X+((E-N)/Math.SQRT2-AX.OFF)*AX.S,2304+AX.Y-(E+N)/Math.SQRT2*.5*AX.S]}
const ll=(x,y)=>[(.25+x/AX.SQ*.25)*360-180,Math.atan(Math.sinh(Math.PI*(1-2*(.25+y/AX.SQ*.25))))*180/Math.PI];
const zoomOf=k=>2+Math.log2(k*AX.SQ/512);/* k : pixels d'écran par pixel d'image */
/* netteté. Le niveau 8 a un pixel par pixel du cadre, le 9 deux ; le 9 n'existe que du centre à l'aéroport.
   On ne laisse jamais agrandir une tuile de plus d'un quart ; un écran dense demande un niveau de plus pour la même vue. */
/* zones au niveau le plus fin (en tuiles de ce niveau, 256 px du cadre chacune) : du centre à l'aéroport, Cycas Villa, Cycas Apartment */
const FINE9=[[18,8,50,26],[0,13,11,20],[54,22,67,29]].map(b=>b.map(n=>n*256)),DENSE=(window.devicePixelRatio||1)>1.4;
const deep=(x,y)=>base.lv[1]&&FINE9.some(b=>x>b[0]+300&&x<b[2]-300&&y>b[1]+250&&y<b[3]-250)?base.lv[1]:base.lv[0];
const sharp=(x,y)=>1.25*2**(deep(x,y)-8)/(DENSE?2:1);
/* vue d'un logement : à cette échelle une tuile tombe pile sur les pixels de l'écran */
const NEAR=.5;
const inside=([x,y],m)=>x>m&&x<AX.W-m&&y>m&&y<AX.H-m;
/* quelques lieux nommés sur le dessin : fr, en, es, ar ; le rang dit à partir de quel zoom */
const MARKS=[
  [1,31.62583,-7.98892,'Jemaa el-Fna','Jemaa el-Fna','Jemaa el-Fna','جامع الفنا'],
  [1,31.64147,-8.00291,'Jardin Majorelle','Majorelle Garden','Jardín Majorelle','حديقة ماجوريل'],
  [1,31.61411,-8.01917,'La Ménara','Menara Gardens','La Menara','المنارة'],
  [1,31.59385,-7.97678,'L\'Agdal','Agdal Gardens','El Agdal','أكدال'],
  [1,31.63218,-8.00829,'Guéliz','Gueliz','Guéliz','جليز'],
  [2,31.62256,-8.00831,'Hivernage','Hivernage','Hivernage','الحي الشتوي'],
  [2,31.62366,-7.99358,'Koutoubia','Koutoubia','Koutoubia','الكتبية'],
  [2,31.62163,-7.98194,'Palais Bahia','Bahia Palace','Palacio de la Bahía','قصر الباهية'],
  [2,31.63199,-7.98604,'Médersa Ben Youssef','Ben Youssef Madrasa','Madraza Ben Youssef','مدرسة ابن يوسف'],
  [2,31.63399,-7.99899,'Bab Doukkala','Bab Doukkala','Bab Doukkala','باب دكالة']];

/* ---------- état ---------- */
const S={root:null,sm:null,panel:null,items:[],sig:'',city:'',sel:null,sp:[],on:-1,ways:null,v:null,tk:0,raf:0,moved:false,awake:false};
const V={};
/* la traduction change la largeur des pastilles après coup : on replace */
let rq=0;const ro=window.ResizeObserver?new ResizeObserver(()=>{cancelAnimationFrame(rq);rq=requestAnimationFrame(()=>{edges();tidy()})}):null;
const item=()=>S.items.find(x=>x.r.id===S.sel);

function items(){
  const out=[];
  (window.SV.acc||[]).forEach(r=>{const p=where(r);if(!p)return;
    const mk=R.hav([p.lng,p.lat],[HOME.lng,HOME.lat])<40,seg=String(r.loc||'').split(',')[0].trim();
    out.push({r,p,mk,city:mk?'Marrakech':seg||'Maroc',in:mk&&inside(axo(p.lat,p.lng),240)})});
  return out}
/* villes : une pastille par ville (à partir de deux), la ville qui compte le plus de logements d'abord */
function cities(){const m=new Map();S.items.forEach(it=>m.set(it.city,(m.get(it.city)||0)+1));return [...m].sort((a,b)=>b[1]-a[1])}
function chips(){
  const c=cities();if(!c.some(x=>x[0]===S.city))S.city=c.length?c[0][0]:'';
  S.ch.hidden=c.length<2;
  const sig=JSON.stringify(c);
  if(S.ch._s!==sig){S.ch._s=sig;S.ch.innerHTML=c.map(([n,k])=>'<button type="button" data-city="'+esc(n)+'">'+esc(n)+' <small>'+k+'</small></button>').join('')}
  S.ch.querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.city===S.city)))}

function shell(){
  const root=document.createElement('div');root.className='sm-wrap';
  root.innerHTML='<p class="sm-cap">Touchez un repère pour voir le logement et les trajets vers l\'aéroport, le centre-ville et les gares.</p>'+
   '<div class="sm-cities" role="group" aria-label="Villes" hidden></div><div class="sm sm-busy" role="region" aria-label="Carte des logements"><div class="sm-map" data-v="plan"></div><div class="sm-map" data-v="axo"></div><div class="sm-edges"></div><p class="sm-off" role="status" hidden>La carte est momentanément indisponible.</p><aside class="sm-panel" aria-live="polite" aria-hidden="true"></aside></div>';
  S.root=root;S.ch=root.querySelector('.sm-cities');S.panel=root.querySelector('.sm-panel');S.sm=root.querySelector('.sm');S.ed=root.querySelector('.sm-edges');S.off=root.querySelector('.sm-off');
  S.ch.addEventListener('click',e=>{const b=e.target.closest('[data-city]');if(!b)return;S.city=b.dataset.city;chips();if(S.sel)close();else show(1000)});
  S.panel.addEventListener('click',e=>{
    if(e.target.closest('[data-x]')){close(e.detail===0);return}
    const s=e.target.closest('[data-spot]');if(s)trip(+s.dataset.spot)});
  root.addEventListener('keydown',e=>{if(e.key==='Escape'&&S.sel){e.stopPropagation();close(true)}});
  swipe();
  /* mobile : les boutons flottants s'effacent tant que la carte passe dessous, pour ne pas couvrir ses repères */
  try{new IntersectionObserver(es=>document.body.classList.toggle('sm-under',es[es.length-1].isIntersecting),{rootMargin:'-78% 0px -9% 0px'}).observe(S.sm)}catch(e){}
  const wake=()=>{S.awake=true;show(0)};
  try{const io=new IntersectionObserver(es=>{if(es.some(e=>e.isIntersecting)){io.disconnect();wake()}},{rootMargin:'1400px'});io.observe(root)}catch(e){wake()}
}

/* ---------- les deux vues ---------- */
const HELP={fr:['Ctrl + molette pour zoomer','⌘ + molette pour zoomer','Deux doigts pour déplacer la carte'],
  en:['Ctrl + scroll to zoom','⌘ + scroll to zoom','Use two fingers to move the map'],
  es:['Ctrl + rueda para hacer zoom','⌘ + rueda para hacer zoom','Usa dos dedos para mover el mapa'],
  de:['Strg + Scrollen zum Zoomen','⌘ + Scrollen zum Zoomen','Karte mit zwei Fingern bewegen'],
  ru:['Ctrl + прокрутка для масштаба','⌘ + прокрутка для масштаба','Двигайте карту двумя пальцами'],
  zh:['按住 Ctrl 并滚动以缩放','按住 ⌘ 并滚动以缩放','用两根手指移动地图'],
  ja:['Ctrl + スクロールでズーム','⌘ + スクロールでズーム','2本の指で地図を動かします'],
  ko:['Ctrl + 스크롤로 확대/축소','⌘ + 스크롤로 확대/축소','두 손가락으로 지도를 움직이세요'],
  ar:['Ctrl مع العجلة للتكبير','⌘ مع العجلة للتكبير','استخدموا إصبعين لتحريك الخريطة']};
const ZOOM={fr:['Agrandir','Réduire'],en:['Zoom in','Zoom out'],es:['Acercar','Alejar'],ar:['تكبير','تصغير'],de:['Vergrößern','Verkleinern'],ru:['Приблизить','Отдалить'],zh:['放大','缩小'],ja:['拡大','縮小'],ko:['확대','축소']};
function axoStyle(size){
  const u=new URL('.',new URL(base.axo+'x',document.baseURI)).href+'{z}/{x}_{y}.webp?v='+base.rev,e=.5;
  const box=(x0,y0,x1,y1)=>{const a=ll(x0+e,y1-e),b=ll(x1-e,y0+e);return [a[0],a[1],b[0],b[1]]};
  const src=(o,z0,z1)=>({type:'raster',tiles:[u],tileSize:size,minzoom:z0,maxzoom:z1,bounds:o});
  const [la,lm]=base.lv;
  /* « low » : toute la ville en quelques tuiles légères, affichées tout de suite ; le détail vient se poser dessus */
  return {version:8,sources:{low:src(box(0,0,AX.W,AX.H),3,4),all:src(box(0,0,AX.W,AX.H),3,la),...(lm?Object.fromEntries(FINE9.map((b,i)=>['med'+i,src(box(...b),lm,lm)])):{})},/* le niveau 9, très détaillé, n'existe que du centre à l'aéroport */
    layers:[{id:'bg',type:'background',paint:{'background-color':PAPER}},
      {id:'low',type:'raster',source:'low',paint:{'raster-fade-duration':0}},
      {id:'all',type:'raster',source:'all',paint:{'raster-fade-duration':140}},
      ...(lm?FINE9.map((b,i)=>({id:'med'+i,type:'raster',source:'med'+i,minzoom:lm-Math.log2(512/size)-.01,paint:{'raster-fade-duration':140}})):[])]}}
function view(n){
  if(V[n])return V[n].ready;
  const v=V[n]={n,map:null,gl:null,pins:{},marks:[],sig:'',P:n==='axo'?(lat,lng)=>ll(...axo(lat,lng)):(lat,lng)=>[lng,lat]};
  v.ready=build(v).then(ok=>{if(ok)return v;try{v.map&&v.map.remove()}catch(e){}v.map=null;delete V[n];return null});
  return v.ready}
async function build(v){
  if(!R.webgl())return false;
  try{v.gl=await R.lib()}catch(e){return false}
  const ax=v.n==='axo',box=S.sm.querySelector('[data-v="'+v.n+'"]'),h=HELP[lang()]||HELP.fr,z=ZOOM[lang()]||ZOOM.fr;
  box.replaceChildren();
  return new Promise(res=>{
    let m,done=false;const fin=ok=>{if(done)return;done=true;clearTimeout(t);res(ok)};
    const t=setTimeout(()=>fin(false),12000);
    /* MapLibre agrandit une tuile jusqu'à deux fois avant de changer de niveau, d'où le flou. On règle le côté des tuiles pour qu'au recul
       maximal (la vue d'ouverture) une tuile tombe pile sur les pixels de l'écran ; chaque cran de zoom entier au-dessus est net lui aussi (v.z0 + n). */
    if(ax){v.z0=zoomOf(Math.max((S.sm.clientWidth||350)/AX.W,(S.sm.clientHeight||500)/AX.H));v.T=512/2**(Math.ceil(v.z0)-v.z0)/(DENSE?2:1)}
    try{m=v.map=new v.gl.Map({container:box,style:ax?axoStyle(v.T):base.style,center:ax?ll(4100+AX.X,2500+AX.Y):[HOME.lng,HOME.lat],zoom:ax?zoomOf(.16):11,
      maxZoom:ax?top(v,7000,4300):18,renderWorldCopies:!ax,attributionControl:false,cooperativeGestures:true,fadeDuration:0,dragRotate:false,pitchWithRotate:false,
      pixelRatio:Math.min(window.devicePixelRatio||1,2),canvasContextAttributes:{antialias:false},
      locale:{'CooperativeGesturesHandler.WindowsHelpText':h[0],'CooperativeGesturesHandler.MacHelpText':h[1],'CooperativeGesturesHandler.MobileHelpText':h[2],'NavigationControl.ZoomIn':z[0],'NavigationControl.ZoomOut':z[1]}})}catch(e){return fin(false)}
    m.touchZoomRotate.disableRotation();m.keyboard.disableRotation();
    m.addControl(new v.gl.NavigationControl({showCompass:false}),'top-left');
    m.addControl(new v.gl.AttributionControl({compact:true,customAttribution:ax?'© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>':undefined}),'bottom-left');
    m.once('style.load',()=>{try{/* sans attendre les tuiles : la carte se montre tout de suite et se précise */
      if(!ax)R.tint(m);
      const none={type:'FeatureCollection',features:[]},cap={'line-cap':'round','line-join':'round'},w=ax?(a,b)=>['interpolate',['linear'],['zoom'],zoomOf(.125),a,zoomOf(1),b]:(a,b)=>['interpolate',['linear'],['zoom'],8,a,15,b];
      /* le trajet : un trait d'encre fin sur un liseré clair, avec une ombre légère pour le détacher du dessin */
      m.addSource('sm-r',{type:'geojson',data:none});
      m.addLayer({id:'sm-shade',type:'line',source:'sm-r',layout:cap,paint:{'line-color':INK,'line-opacity':.22,'line-blur':5,'line-width':w(8,11),'line-translate':[0,1.5]}});
      m.addLayer({id:'sm-case',type:'line',source:'sm-r',layout:cap,paint:{'line-color':'#FFFBF3','line-width':w(5.5,7.5)}});
      m.addLayer({id:'sm-line',type:'line',source:'sm-r',layout:cap,paint:{'line-color':INK,'line-width':w(2.4,3.4)}});
      const a=box.querySelector('.maplibregl-ctrl-attrib');if(a){a.classList.remove('maplibregl-compact-show');a.removeAttribute('open')}
      if(ax)MARKS.forEach(k=>{const el=document.createElement('span');el.className='sm-mark';el.setAttribute('translate','no');el.setAttribute('aria-hidden','true');/* MapLibre écrit l'opacité du repère : la nôtre va sur l'enfant */
        el.appendChild(document.createElement('span')).textContent=k[{fr:3,en:4,es:5,ar:6,de:4,ru:4,zh:4,ja:4,ko:4}[lang()]||3];
        v.marks.push({rank:k[0],el:el.firstChild,mk:new v.gl.Marker({element:el,anchor:'center',offset:[0,-8]}).setLngLat(v.P(k[1],k[2])).addTo(m)})});
      let last=0;
      m.on('move',()=>{if(S.v!==v)return;edges();const n=performance.now();if(n-last>90){last=n;tidy()}});
      m.on('moveend',()=>{if(S.v===v){edges();tidy();crisp(v);if(!v.map.isMoving())leash(v)}});
      m.on('movestart',e=>{if(e.originalEvent)S.moved=true});
      m.on('resize',()=>{if(S.v!==v)return;leash(v);if(!S.moved||S.sel)aim(0);edges();tidy()});
      fin(true)}catch(e){fin(false)}});
    m.on('error',ev=>{if(!done&&ev&&ev.error&&!ev.tile&&!ev.sourceId)fin(false)})})}
/* hors du centre, le dessin est moins fin : si l'on s'y est trop approché, la carte recule doucement jusqu'au net */
/* crans nets : le plus proche, ou le plus haut qui ne dépasse pas z */
const notch=(v,z)=>v.z0+Math.round(z-v.z0),under=(v,z)=>v.z0+Math.floor(z-v.z0+1e-6);
const top=(v,x,y)=>under(v,zoomOf(sharp(x,y)));/* cran le plus proche permis en ce point du dessin */
function crisp(v){
  if(v.n!=='axo'||!v.map||v.map.isMoving())return;
  const c=v.map.getCenter(),x=((c.lng+180)/360-.25)*4*AX.SQ,y=((1-Math.log(Math.tan(Math.PI/4+c.lat*Math.PI/360))/Math.PI)/2-.25)*4*AX.SQ,z=v.map.getZoom(),lo=v.map.getMinZoom();
  let t=Math.min(top(v,x,y),notch(v,z));if(t<lo-.001)t=z<lo+.3?lo:v.z0+Math.ceil(lo-v.z0-1e-6);
  if(Math.abs(z-t)>.02)v.map.easeTo({zoom:t,duration:ms(240),easing:soft})}
/* ouvrir une fiche ne doit pas attendre : au repos, on demande d'avance les quelques tuiles fines autour de chaque logement du dessin
   (jamais sur une connexion lente ou en mode économie de données) */
function warm(v){
  if(v.n!=='axo'||v.warm)return;v.warm=true;
  const n=navigator.connection;if(n&&(n.saveData||/2g|3g/.test(n.effectiveType||'')))return;
  const u=v.map.getStyle().sources.all.tiles[0],seen=new Set(),list=[];
  S.items.filter(i=>i.in).slice(0,8).forEach(it=>{
    const [x,y]=axo(it.p.lat,it.p.lng),z=Math.min(deep(x,y),Math.floor(Math.min(top(v,x,y),notch(v,zoomOf(NEAR)))+Math.log2(512/v.T)+.01)),t=2**z,px=(.25+x/AX.SQ*.25)*t,py=(.25+y/AX.SQ*.25)*t;
    for(const a of [Math.floor(px-.5),Math.floor(px+.5)])for(const b of [Math.floor(py-.5),Math.floor(py+.5)]){const id=z+'/'+a+'_'+b;if(!seen.has(id)){seen.add(id);list.push(u.replace('{z}/{x}_{y}',id))}}});
  const go=()=>{const f=list.shift();if(!f||S.v!==v)return;fetch(f,{priority:'low'}).catch(()=>{}).then(()=>setTimeout(go,60))};
  (window.requestIdleCallback||setTimeout)(()=>{go();go()},{timeout:4000})}
/* la carte dessinée a des bords : on la tient dans son cadre, sauf quand la fiche a besoin de la pousser sur le côté */
function leash(v,free){
  if(!v.map)return;
  if(v.n!=='axo'){v.map.setMaxBounds([[-17.5,20.5],[0,36.6]]);return}/* plan : on reste au Maroc */
  /* jamais de vide autour du dessin ; fiche ouverte, on laisse seulement de quoi amener un repère du bord dans la partie libre, le vide reste alors sous la fiche */
  const W=S.sm.clientWidth||350,H=S.sm.clientHeight||500,k=Math.max(W/AX.W,H/AX.H),open=free||S.sel,side=!mobile();
  /* la place prise par la fiche, en pixels du dessin, dépend du zoom : avant un déplacement (free) on compte large, à l'arrivée on resserre */
  const kc=free?k:Math.max(k,2**(v.map.getZoom()-2)*512/AX.SQ);
  const ex=open&&side?(S.panel.offsetWidth||336)/kc+60:0,ey=open&&!side?(S.panel.offsetHeight||300)/kc+60:0;
  const a=ll(-ex,AX.H+ey),b=ll(AX.W+ex,0),key=[k,ex,ey].map(n=>n.toFixed(1)).join();
  if(v.lk===key)return;v.lk=key;
  v.map.setMaxBounds(null);v.map.setMinZoom(zoomOf(k));v.map.setMaxBounds([a,b])}

/* ---------- repères ---------- */
const price=r=>r.from?K.money(r.from):'';
const chipOf=r=>{const f=price(r);return f?'<small>dès</small> '+esc(f):esc(r.name)};
function place(v){
  if(v.sig===S.sig)return;v.sig=S.sig;
  ro&&Object.values(v.pins).forEach(p=>ro.unobserve(p.chip));
  Object.values(v.pins).forEach(p=>p.mk.remove());v.pins={};
  S.items.filter(it=>v.n==='plan'||it.in).forEach((it,i)=>{
    const b=document.createElement('button');b.type='button';b.className='sm-pin';b.style.setProperty('--i',i);
    b.setAttribute('aria-label',it.r.name+(price(it.r)?' · '+price(it.r):''));
    b.innerHTML='<span class="sm-in"><span class="sm-chip">'+chipOf(it.r)+'</span><i class="sm-stem" aria-hidden="true"></i><i class="sm-dot" aria-hidden="true"></i></span>';
    b.addEventListener('click',e=>{e.stopPropagation();pick(it.r.id,e.detail===0)});
    const chip=b.querySelector('.sm-chip');ro&&ro.observe(chip);
    v.pins[it.r.id]={el:b,chip,h:14,mk:new v.gl.Marker({element:b,anchor:'bottom',offset:[0,5]}).setLngLat(v.P(it.p.lat,it.p.lng)).addTo(v.map)}});
  if(v.n==='axo'){S.ed.replaceChildren();v.edge=S.items.filter(it=>it.mk).map(it=>{
    const b=document.createElement('button');b.type='button';b.className='sm-edge';
    b.setAttribute('aria-label',it.r.name+(price(it.r)?' · '+price(it.r):''));b.title=it.r.name;
    b.innerHTML='<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.200" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg><span>'+chipOf(it.r)+'</span>';
    b.addEventListener('click',e=>pick(it.r.id,e.detail===0));S.ed.append(b);ro&&ro.observe(b);
    return {el:b,id:it.r.id,in:it.in,ll:v.P(it.p.lat,it.p.lng),w:0,out:null}})}}
/* résidences hors du dessin : au bord de la carte, dans leur direction */
function edges(){
  const v=S.v;if(!v||v.n!=='axo'||!v.edge||S.sel)return;
  const W=S.sm.clientWidth,H=S.sm.clientHeight;
  /* on ne signale que ce qu'on ne voit pas : un repère entré dans la carte quitte le bord */
  const show=v.edge.filter(e=>{const p=v.map.project(e.ll),out=!e.in||p.x<14||p.x>W-14||p.y<44||p.y>H-6;if(out!==e.out){e.out=out;e.el.classList.toggle('sm-out',out);e.el.tabIndex=out?0:-1}
    if(e.in&&v.pins[e.id])v.pins[e.id].el.classList.toggle('sm-gone',out);return out});
  if(mobile()){/* petit écran : une rangée en bas, la flèche garde la direction */
    const C={x:W/2,y:H/2},b=S.ed.getBoundingClientRect(),m=S.sm.getBoundingClientRect();v.rects=null;
    v.foot=show.length?[b.left-m.left,b.top-m.top,b.right-m.left,b.bottom-m.top]:null;
    show.forEach(e=>{const p=v.map.project(e.ll);e.el.style.transform='';e.el.firstChild.style.transform='rotate('+Math.atan2(p.y-C.y,p.x-C.x).toFixed(3)+'rad)'});return}
  v.foot=null;const used=[];
  v.rects=show.map(e=>{
    e.w=e.el.offsetWidth||e.w||90;const hh=17,hw=e.w/2,p=v.map.project(e.ll),cx=W/2,cy=H/2,dx=p.x-cx,dy=p.y-cy;
    const bx=W/2-hw-10,by=H/2-hh-12,t=Math.min(1,bx/(Math.abs(dx)||1e-6),by/(Math.abs(dy)||1e-6));
    return {e,hw,hh,x:cx+dx*t,y:cy+dy*t,a:Math.atan2(dy,dx),side:Math.abs(dx)*by>Math.abs(dy)*bx}})
   .sort((a,b)=>a.y-b.y||a.x-b.x).map(o=>{
    /* deux au même endroit : le suivant glisse le long du bord */
    for(let i=0;i<8;i++){const c=used.find(u=>Math.abs(u.x-o.x)<u.hw+o.hw+6&&Math.abs(u.y-o.y)<u.hh+o.hh+6);if(!c)break;
      if(o.side)o.y=c.y+c.hh+o.hh+7;else o.x=c.x+(o.a>-Math.PI/2&&o.a<Math.PI/2?-1:1)*(c.hw+o.hw+7)}
    if(o.y>H-o.hh-12){/* plus de place en bas : on remonte la pile */const d=o.y-(H-o.hh-12);o.y-=d;used.filter(u=>Math.abs(u.x-o.x)<u.hw+o.hw).forEach(u=>{u.y-=d})}
    used.push(o);return o});
  v.rects.forEach(o=>{o.e.el.style.transform='translate('+(o.x-o.hw).toFixed(1)+'px,'+(o.y-o.hh).toFixed(1)+'px)';o.e.el.firstChild.style.transform='rotate('+o.a.toFixed(3)+'rad)'})}
/* des tiges plus ou moins hautes pour que les prix ne se recouvrent jamais ; les noms de lieux s'effacent sous un repère */
function tidy(){
  const v=S.v;if(!v||!v.map)return;
  S.sm.classList.toggle('sm-far',v.n==='plan'&&v.map.getZoom()<9.500);
  const put=v.n==='axo'&&!S.sel&&v.rects?v.rects.map(o=>[o.x-o.hw,o.y-o.hh,o.x+o.hw,o.y+o.hh]):[];
  if(v.n==='axo'&&S.sel)Object.values(v.pins).forEach(p=>p.el.classList.remove('sm-gone'));
  const W=S.sm.clientWidth,foot=[],hit=(r,g)=>put.find(p=>r[0]<p[2]+g&&r[2]>p[0]-g&&r[1]<p[3]+g&&r[3]>p[1]-g);
  if(v.n==='axo'&&!S.sel&&v.foot)put.push(v.foot);
  const all=Object.entries(v.pins).map(([id,p])=>({id,p,q:v.map.project(p.mk.getLngLat())}));
  /* une pastille ne cache pas non plus le point d'un autre repère */
  const dot=(r,q)=>{const o=all.find(o=>Math.hypot(o.q.x-q.x,o.q.y-q.y)>16&&r[0]<o.q.x+8&&r[2]>o.q.x-8&&r[1]<o.q.y+8&&r[3]>o.q.y-8);return o&&[0,o.q.y-10]};
  all.sort((a,b)=>(b.id===S.sel)-(a.id===S.sel)||b.q.y-a.q.y).forEach(({id,p,q},i)=>{
    const c=p.chip,w=(c.offsetWidth||80)/2,H=c.offsetHeight||30;let h=14,dx=0;
    for(let k=0;k<8;k++){
      /* près d'un bord, la pastille glisse sur sa tige pour rester entière */
      const lo=q.y-h-H<98?60:8,on=q.x>0&&q.x<W;dx=on?Math.max(lo-(q.x-w),0)+Math.min(W-8-(q.x+w),0):0;dx=Math.max(8-w,Math.min(w-8,dx));
      const r=[q.x-w+dx,q.y-h-H,q.x+w+dx,q.y-h],o=hit(r,5)||dot(r,q);if(!o||h>170){put.push(r);break}h=Math.max(h+4,q.y-o[1]+6)}
    foot.push([q.x-10,q.y-h,q.x+10,q.y+7]);
    if(Math.abs(dx-(p.dx||0))>.5){p.dx=dx;p.el.style.setProperty('--dx',dx.toFixed(0)+'px')}
    if(h!==p.h){p.h=h;p.el.style.setProperty('--h',h.toFixed(0)+'px')}
    p.el.classList.toggle('on',id===S.sel);p.el.style.zIndex=id===S.sel?500:100+i});
  if(S.poi){const q=v.map.project(S.poi.getLngLat()),e=S.poi.getElement(),w=e.offsetWidth/2,h=e.offsetHeight;
    e.style.setProperty('--dx',(Math.max(8-(q.x-w),0)+Math.min(W-8-(q.x+w),0)).toFixed(0)+'px');put.push([q.x-w,q.y-h,q.x+w,q.y+8])}
  if(v.marks.length){const z=v.map.getZoom();put.push(...foot);
    v.marks.forEach(k=>{const q=v.map.project(k.mk.getLngLat()),w=(k.el.offsetWidth||80)/2,r=[q.x-w,q.y-18,q.x+w,q.y+2],
      ok=(k.rank===1?z>zoomOf(.115):z>zoomOf(.2))&&r[0]>4&&r[2]<W-4&&!hit(r,4);k.el.classList.toggle('ok',ok);if(ok)put.push(r)})}}

/* ---------- caméra ---------- */
function pad(){
  const v2=()=>S.v&&S.v.n==='axo'?S.ed.offsetHeight+24:40;
  const W=S.sm.clientWidth||320,H=S.sm.clientHeight||420,mob=mobile(),ph=S.panel.offsetHeight||H*.45,pw=S.panel.offsetWidth||336;
  const p=mob?{top:78,left:46,right:46,bottom:S.sel?ph+36:v2()}:{top:86,left:76,bottom:56,right:S.sel?pw+76:76};
  /* jamais plus de marge que de carte : sinon MapLibre refuse d'ajuster */
  const cut=(a,b,L)=>{if(p[a]+p[b]>L-90){const k=Math.max(0,L-90)/(p[a]+p[b]);p[a]*=k;p[b]*=k}};cut('top','bottom',H);cut('left','right',W);
  return p}
function fit(v,pts,dur,max){
  const b=pts.reduce((bb,p)=>bb.extend(p),new v.gl.LngLatBounds(pts[0],pts[0])),c=v.map.cameraForBounds(b,{padding:pad(),maxZoom:max});
  if(!c)return;
  /* le dessin a un zoom minimal : on garde alors le centre voulu, dans la partie libre de la carte */
  const q=pad(),z=Math.max(v.map.getMinZoom(),v.n==='axo'?under(v,c.zoom):c.zoom);
  fly(v,b.getCenter(),z,dur,[(q.left-q.right)/2,(q.top-q.bottom)/2])}
function fly(v,center,zoom,dur,offset){
  const o={center,zoom,offset,easing:soft};
  /* loin : la caméra prend un peu de hauteur, puis redescend */
  if(dur){const p=v.map.project(center),d=Math.hypot(p.x-S.sm.clientWidth/2,p.y-S.sm.clientHeight/2);
    if(d>S.sm.clientWidth*1.200){v.map.flyTo({center,zoom,offset,curve:1.250,duration:Math.min(2200,dur*1.900),essential:true});return}}
  if(dur)v.map.easeTo({...o,duration:dur,essential:true});else v.map.easeTo({...o,duration:0})}
/* où regarder, selon ce qui est ouvert : un trajet, un logement, ou toute la ville */
function aim(dur){
  const v=S.v;if(!v||!v.map)return;
  const ax=v.n==='axo';let it=item();dur=ms(dur||0);
  if(ax&&it&&!it.in)it=null;/* plan indisponible : on garde la ville entière */
  const near=ax&&it?Math.min(top(v,...axo(it.p.lat,it.p.lng)),notch(v,zoomOf(NEAR))):13.400;
  if(it&&S.ways){fit(v,S.ways.map(c=>v.P(c[1],c[0])).concat([v.P(it.p.lat,it.p.lng)]),dur,ax?near:15);return}
  if(it){const q=pad();fly(v,v.P(it.p.lat,it.p.lng),near,dur,[(q.left-q.right)/2,(q.top-q.bottom)/2]);return}
  /* à Marrakech on ouvre sur le cœur de la ville, là où le dessin vit ; le reste est signalé au bord et tient dans le cadre en dézoomant */
  const L=S.items.filter(i=>i.city===S.city);let A=ax?L.filter(i=>i.in):L;
  if(ax){const near=A.filter(i=>R.hav([i.p.lng,i.p.lat],[HOME.lng,HOME.lat])<5.500);if(near.length)A=near}
  if(ax&&!A.length){fly(v,v.P(HOME.lat,HOME.lng),notch(v,zoomOf(.2)),dur,[0,0]);return}
  /* écran étroit : le dessin ne peut pas reculer assez pour tout montrer ; on garde alors les plus proches du centre, le reste est signalé au bord */
  if(ax){const far=i=>R.hav([i.p.lng,i.p.lat],[HOME.lng,HOME.lat]),zm=zoomOf(Math.max((S.sm.clientWidth||350)/AX.W,(S.sm.clientHeight||500)/AX.H));/* le recul permis (voir leash) */A=A.slice().sort((a,b)=>far(a)-far(b));
    while(A.length>1){const P=A.map(i=>v.P(i.p.lat,i.p.lng)),c=v.map.cameraForBounds(P.reduce((b,p)=>b.extend(p),new v.gl.LngLatBounds(P[0],P[0])),{padding:pad()});if(!c||c.zoom>=zm)break;A.pop()}}
  fit(v,A.map(i=>v.P(i.p.lat,i.p.lng)),dur,ax?zoomOf(.3):13)}
/* le dessin sert à Marrakech ; le plan au reste, et à ce qui sort du cadre */
function wants(){
  const it=item();
  if(it)return it.in&&!(S.ways&&!S.ways.every(c=>inside(axo(c[1],c[0]),0)))?'axo':'plan';
  return S.items.some(i=>i.mk&&i.city===S.city)?'axo':'plan'}
async function show(dur){
  if(!S.awake)return null;
  const tk=++S.tk,n=wants();
  if(!V[n]||!V[n].map)S.sm.classList.add('sm-busy');
  let v=await view(n);if(tk!==S.tk)return null;
  if(!v&&(n==='axo'||S.items.some(i=>i.city===S.city&&i.in))){v=await view(n==='axo'?'plan':'axo');if(tk!==S.tk)return null}
  S.sm.classList.remove('sm-busy');S.off.hidden=!!v;
  if(!v){if(!S.v)S.root.style.display='none';else S.sm.removeAttribute('data-view');S.v=null;return null}
  S.root.style.display='';
  place(v);
  const swap=S.v!==v,first=!S.v;S.v=v;S.moved=false;
  v.map.resize();v.map.stop();leash(v,true);
  if(swap){
    S.sm.dataset.view=v.n;aim(0);
  }else aim(dur);
  edges();tidy();
  const tight=()=>{if(S.v===v&&!S.sel)leash(v)};
  if(v.map.isMoving())v.map.once('moveend',tight);else tight();
  S.sm.classList.add('sm-in');
  if(v.map.loaded())warm(v);else v.map.once('idle',()=>warm(v));
  return v}

/* ---------- trajet ---------- */
const line=(v,c)=>{const s=v&&v.map&&v.map.getSource('sm-r');if(s)s.setData(c&&c.length>1?{type:'Feature',properties:{},geometry:{type:'LineString',coordinates:c}}:{type:'FeatureCollection',features:[]})};
function wipe(){
  S.ways=null;S.sm.classList.remove('sm-trip');
  if(S.poi){S.poi.remove();S.poi=null}
  Object.values(V).forEach(v=>line(v,null))}
/* le trajet entier, d'un coup, et le nom de l'arrivée avec sa durée */
function trace(v,way,s,val){
  const c=way.map(p=>v.P(p[1],p[0]));
  const el=document.createElement('div');el.className='sm-poi';el.innerHTML='<span class="sm-in"><span class="sm-pc"><b>'+esc(s.n)+'</b><em translate="no">'+fmtT(val.min)+'</em></span><i></i></span>';
  S.poi=new v.gl.Marker({element:el,anchor:'bottom',offset:[0,8]}).setLngLat(v.P(s.to.lat,s.to.lng)).addTo(v.map);el.style.zIndex=400;
  line(v,val.c?c:null);tidy()}
async function trip(i){
  const it=item(),s=S.sp[i];if(!it||!s)return;
  const off=S.on===i,id=S.sel;S.on=off?-1:i;
  S.panel.querySelectorAll('[data-spot]').forEach((b,k)=>b.setAttribute('aria-pressed',String(k===S.on)));
  wipe();
  if(off){show(800);return}
  const val=await drive(it.p,s.to);if(S.sel!==id||S.on!==i)return;
  /* le tracé suit les rues, de la plus proche du logement à la plus proche de l'arrivée ; sans tracé réel, seuls les deux bouts cadrent la carte */
  S.ways=val.c||[[it.p.lng,it.p.lat],[s.to.lng,s.to.lat]];
  const way=S.ways,v=await show(700);if(!v||S.ways!==way)return;
  if(v.n==='axo'&&!it.in)return;
  S.sm.classList.add('sm-trip');
  trace(v,way,s,val)}

/* ---------- fiche ---------- */
function pick(id,kb){
  const it=S.items.find(x=>x.r.id===id);if(!it||S.sel===id)return;
  const was=S.sel;wipe();S.sel=id;S.city=it.city;S.on=-1;S.sp=spots(it.p);chips();
  const fill=()=>{panel(it);S.sm.classList.add('open');S.panel.setAttribute('aria-hidden','false');if(kb)S.panel.querySelector('.sm-x').focus({preventScroll:true})};
  fill();S.panel.classList.toggle('sm-swap',!!was);
  /* mobile : la carte entière doit tenir au-dessus de la barre du bas, sinon la fiche passe dessous */
  if(phone()){const r=S.sm.getBoundingClientRect(),low=innerHeight-88;if(r.bottom>low||r.top<64)scrollBy({top:Math.min(r.bottom-low,r.top-64),behavior:still()?'auto':'smooth'})}
  show(1000);times()}
function times(){const id=S.sel,it=item();
  S.sp.forEach((s,i)=>drive(it.p,s.to).then(v=>{if(S.sel!==id)return;const el=S.panel.querySelector('[data-spot="'+i+'"] .sm-t');if(el)el.innerHTML='<b translate="no">'+fmtT(v.min)+'</b><span translate="no">'+(v.est?'≈ ':'')+fmtK(v.km)+'</span>'}))}
function close(kb){
  const id=S.sel;wipe();S.sel=null;S.on=-1;S.sm.classList.remove('open');S.panel.setAttribute('aria-hidden','true');
  show(900).then(v=>{if(kb&&v&&v.pins[id])v.pins[id].el.focus({preventScroll:true})})}
function panel(it){
  const r=it.r,from=price(r);
  S.panel.innerHTML='<i class="sm-grip" aria-hidden="true"></i><button type="button" class="sm-x" data-x aria-label="Fermer"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>'+
   '<a class="sm-ph" href="'+esc(U('logement/'+r.id))+'" tabindex="-1" aria-hidden="true">'+(r.cover?'<img src="'+esc(K.img(r.cover))+'" alt="">':'')+'</a>'+
   '<div class="sm-bd"><div class="sm-hd"><h3>'+esc(r.name)+'</h3><p class="sm-loc">'+esc(r.loc||it.city)+'</p>'+(it.p.exact?'':'<p class="sm-hint">Position approximative.</p>')+
   (from?'<p class="sm-pr">dès <b>'+esc(from)+'</b> / nuit</p>':'')+'</div>'+
   (S.sp.length?'<h4>Trajets depuis le logement</h4><ul class="sm-sp">'+S.sp.map((s,i)=>'<li><button type="button" data-spot="'+i+'" aria-pressed="false"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'+s.ic+'</svg><span class="sm-n"><b>'+s.n+'</b><small>'+esc(s.to.name)+'</small></span><span class="sm-t"><i class="sm-w" aria-hidden="true"></i></span></button></li>').join('')+'</ul>':'')+
   '<a class="btn sm-go" href="'+esc(U('logement/'+r.id))+'">Voir le logement</a></div>';
  S.panel.scrollTop=0;S.panel.style.transform=''}
/* mobile : la feuille se referme en la glissant vers le bas */
function swipe(){
  let y0=null,dy=0;const P=S.panel;
  P.addEventListener('touchstart',e=>{y0=phone()&&e.touches.length===1&&P.scrollTop<=0?e.touches[0].clientY:null;dy=0},{passive:true});
  P.addEventListener('touchmove',e=>{if(y0==null)return;dy=e.touches[0].clientY-y0;if(dy<=0){if(P.style.transform)P.style.transform='';return}
    if(e.cancelable)e.preventDefault();P.classList.add('sm-drag');P.style.transform='translateY('+dy+'px)'},{passive:false});
  const up=()=>{if(y0==null)return;y0=null;P.classList.remove('sm-drag');P.style.transform='';if(dy>80)close();dy=0};
  P.addEventListener('touchend',up);P.addEventListener('touchcancel',up)}

/* la liste à côté de la carte : survoler un logement désigne son repère (ou sa pastille au bord) */
let hot='';
function point(id){
  if(id===hot)return;hot=id;
  Object.values(V).forEach(v=>{Object.entries(v.pins).forEach(([k,p])=>p.el.classList.toggle('hot',k===id));(v.edge||[]).forEach(e=>e.el.classList.toggle('hot',e.id===id))})}
const idOf=e=>{const a=e.target.closest&&e.target.closest('.stay2 a.card[href]'),m=a&&a.getAttribute('href').match(/logement\/([^/?#]+)/);return m?decodeURIComponent(m[1]):''};
document.addEventListener('mouseover',e=>point(idOf(e)));
document.addEventListener('focusin',e=>point(idOf(e)));

/* ---------- API ---------- */
function mount(slot){
  if(!slot||!window.SV)return;
  const list=items();
  if(!list.length){slot.replaceChildren();return}/* aucune position connue : pas de carte */
  if(!S.root)shell();
  const moved=S.root.parentNode!==slot;
  if(moved)slot.replaceChildren(S.root);
  const sig=JSON.stringify([lang(),list.map(i=>[i.r.id,i.r.name,i.r.loc,price(i.r),i.r.cover,i.p])]);
  if(sig!==S.sig){
    S.sig=sig;S.items=list;const gone=S.sel&&!item();
    chips();
    if(gone)close();
    else{if(S.sel){const on=S.on;S.sp=spots(item().p);panel(item());times();const b=S.panel.querySelector('[data-spot="'+on+'"]');if(b)b.setAttribute('aria-pressed','true')}
      if(!S.ways)show(0);else if(S.v){place(S.v);tidy()}}}
  if(moved&&S.v)requestAnimationFrame(()=>{try{S.v.map.resize()}catch(e){}})}
window.StaysMap={mount,base,spots,where,view:n=>V[n]&&V[n].map};
})();
