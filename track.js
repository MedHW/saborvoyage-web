/* Mesure d'audience anonyme de Sabor Voyage.
   Ce que l'on mesure : pages vues, temps passé, étapes de réservation, erreurs rencontrées, résultat du paiement.
   Ce que l'on ne mesure PAS : nom, e-mail, téléphone, adresse saisie, IP (non enregistrée), cookies (aucun).
   L'identifiant de visite est aléatoire et disparaît à la fermeture de l'onglet (sessionStorage).
   Do Not Track, Global Privacy Control et le lien « Ne plus me mesurer » du pied de page coupent tout. */
(function(){
const API=(window.SV_API||'https://admin.saborvoyage.com')+'/api/stat';
const KEY='sv_nostat';
let ls=null;try{ls=window.localStorage}catch(e){}
const qs=new URLSearchParams(location.search);
if(qs.get('stats')==='off'&&ls){ls.setItem(KEY,'1')}
if(qs.get('stats')==='on'&&ls){ls.removeItem(KEY)}
const optedOut=()=>{try{return ls&&ls.getItem(KEY)==='1'}catch(e){return false}};
/* appareil de l'équipe : témoin posé à la connexion à l'administration, au calendrier ou à l'application (jamais chez un visiteur) */
const team=/(?:^|;\s*)sv_team=\d/.test(document.cookie);
const dnt=navigator.doNotTrack==='1'||window.doNotTrack==='1'||navigator.globalPrivacyControl===true;
const off=dnt||navigator.webdriver||team||optedOut()||!/^https?:$/.test(location.protocol)||/^(localhost|127\.|\[::1\])/.test(location.hostname);
const NOOP={on:false,stay(){},ev(){},err(){},step(){},search(){},bo(){},setCtx(){},pay:p=>p,view(){},optedOut,toggle(){return false},dnt};
if(off){window.Stats=NOOP;
  /* même désactivé, le lien du pied de page doit pouvoir réactiver la mesure */
  window.Stats.toggle=()=>{if(dnt||team)return false;try{ls.removeItem(KEY)}catch(e){}return true};return}

const ss=(()=>{try{return window.sessionStorage}catch(e){return null}})();
const rnd=()=>{const a=new Uint8Array(9);(window.crypto||{getRandomValues:x=>x.forEach((_,i)=>x[i]=Math.random()*256)}).getRandomValues(a);return [...a].map(b=>(b%36).toString(36)).join('')};
let sid=ss&&ss.getItem('sv_sid');if(!sid){sid=rnd();ss&&ss.setItem('sv_sid',sid)}
const dev=innerWidth<768?'m':innerWidth<1100?'t':'d';
function source(){
  let s=ss&&ss.getItem('sv_src');if(s)return s;
  const m=(qs.get('utm_medium')||'').toLowerCase(),us=(qs.get('utm_source')||'').toLowerCase();let r='direct';
  let h='';try{h=document.referrer?new URL(document.referrer).hostname.replace(/^www\./,'').toLowerCase():''}catch(e){}
  if(/cpc|ppc|paid|ads|display/.test(m)||qs.get('gclid')||qs.get('fbclid')&&/paid/.test(m))r='ads';
  else if(/mail/.test(m)||/mail|newsletter/.test(us))r='email';
  else if(/social/.test(m)||/facebook|instagram|tiktok|whatsapp|twitter|linkedin|pinterest|youtube/.test(us))r='social';
  else if(h){
    if(h===location.hostname.replace(/^www\./,''))r='site';
    else if(/(^|\.)(google|bing|yahoo|duckduckgo|ecosia|qwant|yandex|baidu|brave)\./.test(h))r='search';
    else if(/(facebook|instagram|fb\.com|t\.co|twitter|x\.com|tiktok|whatsapp|wa\.me|pinterest|youtube|youtu\.be|linkedin|reddit|telegram)/.test(h))r='social';
    else r='other';
  }
  ss&&ss.setItem('sv_src',r);return r;
}
const src=source();
/* Annonce d'où vient la visite : le lien de l'annonce porte ?ad=<code de campagne> (ou, à défaut, utm_campaign d'un lien payant).
   Le code reste dans l'onglet, comme l'identifiant de visite : pas de cookie, rien pour la plateforme publicitaire, et il disparaît à la fermeture. */
function adOf(){
  let v=ss&&ss.getItem('sv_ad');if(v!=null)return v;
  const ok=s=>/^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/.test(s)?s:'';
  let c=ok((qs.get('ad')||'').toLowerCase());
  if(!c&&src==='ads')c=ok((qs.get('utm_campaign')||'').toLowerCase());
  v=c?c+'|'+(qs.get('adid')||'').replace(/[^a-z0-9_\-]/gi,'').slice(0,40):'';
  ss&&ss.setItem('sv_ad',v);return v;
}
const AD=adOf().split('|');
const lang=()=>(window.I18N&&I18N.L)||document.documentElement.lang||'fr';

/* ---- envoi : file d'attente, lot toutes les 2 s, et à la fermeture de l'onglet ---- */
let Q=[],armed=false,timer=0,active=false;
function send(final){
  clearTimeout(timer);timer=0;
  if(!armed||!Q.length)return;
  const body=JSON.stringify(Object.assign({s:sid,d:dev,l:lang(),r:src,e:Q.splice(0,25)},AD[0]?{a:AD[0],ai:AD[1]||''}:{}));
  try{
    if(final&&navigator.sendBeacon&&navigator.sendBeacon(API,new Blob([body],{type:'text/plain'}))){}
    else fetch(API,{method:'POST',body,headers:{'Content-Type':'text/plain'},keepalive:true,credentials:'omit',mode:'cors'}).catch(()=>{});
  }catch(e){}
  if(Q.length)timer=setTimeout(()=>send(false),500);
}
function push(e){Q.push(e);if(Q.length>60)Q.shift();if(armed&&!timer)timer=setTimeout(()=>send(false),2000)}
/* les robots ne bougent pas : on n'envoie rien avant un geste de la personne ou 4 s de page visible */
function arm(){if(armed)return;armed=true;if(Q.length&&!timer)timer=setTimeout(()=>send(false),300)}
['pointerdown','keydown','touchstart','scroll','mousemove'].forEach(t=>addEventListener(t,()=>{lastAct=Date.now();arm()},{passive:true,capture:true}));
setTimeout(()=>{if(!document.hidden)arm()},4000);

/* ---- temps passé : secondes visibles ET actives (un onglet oublié ne compte pas) ---- */
let lastAct=Date.now(),cur=null,secs=0;
setInterval(()=>{if(!document.hidden&&cur&&Date.now()-lastAct<45000&&secs<900)secs++},1000);
let ctx=null; /* dernier produit sur lequel la personne a commencé une réservation */
function endView(){if(cur&&secs>=1)push({t:'dw',k:cur.k,i:cur.i,v:secs});secs=0}
function view(k,i){
  if(cur&&cur.k===k&&cur.i===i)return;
  endView();cur={k,i:i||''};push({t:'pv',k,i:i||''});
}
function route(){
  const PRE=(location.pathname.match(/^\/(en|es|ar|de|ru|zh|ja|ko)(?=\/|$)/)||[''])[0];
  const h=decodeURIComponent(location.pathname.slice(PRE.length)).replace(/^\/+|\/+$/g,'').replace(/\/index\.html$/,'');
  if(h.startsWith('logement/'))view('acc',h.slice(9));
  else if(h.startsWith('excursion/'))view('exc',h.slice(10));
  else if(h==='transfert')view('tr','');
  else if(/^paiement\//.test(h))view('pay','');
  else if(/^gerer(\/|$)/.test(h)){endView();cur=null}   /* gestion d'une réservation : ni compté ni enregistré */
  else if(/^(conditions|annulation|confidentialite|mentions-legales)$/.test(h))view('legal',h);
  else{view('home','');watchSections()}
}
addEventListener('popstate',route);addEventListener('sv:nav',route);
document.addEventListener('visibilitychange',()=>{if(document.hidden){endView();send(true)}});
addEventListener('pagehide',()=>{endView();send(true)});

/* ---- secciones de la portada vistas (una vez por visita) ---- */
const seenSec=new Set();let io=null;
function watchSections(){
  if(!('IntersectionObserver' in window))return;
  setTimeout(()=>{
    io=io||new IntersectionObserver(es=>es.forEach(e=>{if(e.isIntersecting){const id=e.target.id;if(!seenSec.has(id)){seenSec.add(id);push({t:'sec',k:'home',s:id})}io.unobserve(e.target)}}),{threshold:.35});
    ['transferts','logements','excursions'].forEach(id=>{const n=document.getElementById(id);if(n&&!seenSec.has(id))io.observe(n)});
  },700);
}

/* ---- clics : fotos y contacto directo ---- */
document.addEventListener('click',e=>{
  const p=e.target.closest&&e.target.closest('[data-photos]');
  if(p){const [k,id,u]=p.dataset.photos.split(':');let kk=k==='unit'?'acc':k,un='';
    if(k==='unit'&&window.SV){const r=SV.acc.find(x=>x.id===id),uu=r&&r.units[+u];un=uu?uu.id:''}
    push({t:'ph',k:kk,i:id,u:un});return}
  const a=e.target.closest&&e.target.closest('a[href]');if(!a)return;
  const h=a.getAttribute('href')||'';
  if(/wa\.me|whatsapp/i.test(h))push({t:'ct',s:'wa',k:cur?cur.k:'',i:cur?cur.i:''});
  else if(/^tel:/i.test(h))push({t:'ct',s:'tel',k:cur?cur.k:'',i:cur?cur.i:''});
  else if(/^mailto:/i.test(h))push({t:'ct',s:'mail',k:cur?cur.k:'',i:cur?cur.i:''});
},true);

/* ---- errores: se guardan como CODIGO, nunca el texto escrito por la persona ---- */
const CODES=[
  [/déjà réservé|plus disponibles/i,'dates_taken'],
  [/réservation en ligne possible|avant la prise en charge/i,'lead'],
  [/prix a changé/i,'price'],
  [/ne répond pas|service de paiement/i,'gateway'],
  [/pas encore ouvert/i,'closed'],
  [/plus de 8|trop long|sur mesure/i,'far'],
  [/numéro de téléphone|téléphone|chiffres attendus/i,'phone'],
  [/prénom et votre nom|votre nom/i,'name'],
  [/e-mail/i,'email'],
  [/conditions générales/i,'cgv'],
  [/date à venir|est passée|retour doit/i,'date'],
  [/lieu de prise|destination|identiques|aéroport/i,'place'],
  [/trop de demandes|réessayez|attente de paiement/i,'throttle']
];
const seenErr=new Set();
function err(msg,o){
  msg=String(msg||'');if(!msg)return;
  let c='other';for(const [re,code] of CODES)if(re.test(msg)){c=code;break}
  o=o||{};const k=o.k||(ctx?ctx.k:cur?cur.k:''),i=o.i!=null?o.i:(ctx?ctx.i:cur?cur.i:''),u=o.u!=null?o.u:(ctx&&ctx.u||'');
  const key=[c,k,i,u,o.x||''].join('|');if(seenErr.has(key))return;seenErr.add(key);
  push({t:'er',k,i,u,s:c,x:o.x||''});
}
function bo(k,i,u){ctx={k,i:i||'',u:u||''};push({t:'bo',k,i:i||'',u:u||''})}
function step(s,o){o=o||{};const c=ctx||{k:cur?cur.k:'',i:cur?cur.i:'',u:''};push({t:'st',s,k:o.k||c.k,i:o.i!=null?o.i:c.i,u:o.u!=null?o.u:c.u});if(s==='go')send(false)}
/* búsqueda de transfer: guarda el LUGAR elegido de la lista (hotel, riad, calle, barrio, ciudad) y su ciudad, nunca lo que se ha escrito a mano:
   una dirección libre sin elegir se guarda solo como « Autre adresse » + ciudad. Formato por extremo : « lugar|ciudad ». */
const cl=s=>String(s||'').replace(/[|>]/g,' ').replace(/\s+/g,' ').trim();
function place(l){if(!l)return '?|?';const c=cl(l.city).slice(0,20)||'?';
  if(l.free)return 'Autre adresse|'+c;
  const n=cl(String(l.name||'').split(',')[0].replace(/^\d+\s*(bis|ter)?[\s,\-]+/i,'')).slice(0,44);
  return (n||'?')+'|'+c}
/* esquema 2: el lugar completo (id estable, nombre, ciudad, tipo, coordenadas) para poder analizar trayectos y migrar la web sin perder nada */
function pl(l){if(!l)return {};const free=!!l.free;
  return {id:free?'':String(l.id||'').slice(0,64),src:free?'free':l.ext?(l.g||/^g:/.test(l.id||'')?'google':'osm'):'catalog',name:free?'Autre adresse':cl(String(l.name||'').split(',')[0].replace(/^\d+\s*(bis|ter)?[\s,\-]+/i,'')).slice(0,80),city:cl(l.city).slice(0,40),type:String(l.type||'').slice(0,8),lat:free||l.lat==null?null:l.lat,lng:free||l.lng==null?null:l.lng}}
function search(T){push({t:'se',k:'tr',s:T.kind==='city'?'city':'air',v:+T.n||0,x:(place(T.from)+' > '+place(T.to)).slice(0,200),
  p:{kd:T.kind==='city'?'city':'air',tr:T.trip==='ret'?'ret':'one',n:+T.n||0,dt:T.date||'',rd:T.trip==='ret'?T.rdate||'':'',f:pl(T.from),t:pl(T.to)}})}
/* fechas de estancia o excursión al pasar a los datos de contacto : « llegada|salida|personas » */
function stay(B){if(!B)return;const k=B.kind==='tr'?'tr':B.kind;if(k==='acc')push({t:'sy',k:'acc',i:B.item&&B.item.id||'',u:B.unit&&B.unit.id||'',v:+B.n||0,x:[B.a,B.b,+B.n||0].join('|')});
  else if(k==='exc')push({t:'sy',k:'exc',i:B.item&&B.item.id||'',v:+B.n||0,x:[B.d,'',+B.n||0].join('|')})}
/* al crear la reserva el navegador entrega su identificador anónimo: el servidor une así el pago confirmado a la visita */
function pay(p){p.sid=sid;p.sd=dev;p.sr=src;if(AD[0]){p.ad=AD[0];p.adid=AD[1]||''}return p}

window.Stats={on:true,sid,stay,ev:(t,o)=>push(Object.assign({t},o||{})),err,step,search,pay,bo,view,optedOut,dnt,
  toggle(){try{if(optedOut())ls.removeItem(KEY);else ls.setItem(KEY,'1')}catch(e){}return !optedOut()},setCtx(c){ctx=c}};
route();
})();
