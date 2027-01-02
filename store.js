/* Capa de datos del sitio publico. Los datos de arranque vienen de data.js; en cuanto el servidor
   (admin.saborvoyage.com/api/catalogue) responde, sustituyen a los de arranque y se avisa con 'sv:data'. */
(function(){
const SV=window.SV;
const API=window.SV_API=/^essai\./i.test(location.hostname)?'https://admin-essai.saborvoyage.com':'https://admin.saborvoyage.com';   // el sitio de pruebas habla con su propio admin
window.SV_MEDIA=API+'/uploads/';
/* Sitio de pruebas (essai.*): banda visible + PIN del equipo, pedido una vez por móvil. El servidor lo vuelve a comprobar al reservar. */
if(/^essai\./i.test(location.hostname)){(function(){
  const K='sv_essai_key',F=window.fetch.bind(window);
  window.fetch=function(u,o){
    try{const k=localStorage.getItem(K);
      if(k&&typeof u==='string'&&u===API+'/api/booking'&&o&&o.method==='POST'&&typeof o.body==='string'){const b=JSON.parse(o.body);b.essai_key=k;o=Object.assign({},o,{body:JSON.stringify(b)})}}catch(e){}
    return F(u,o)};
  function post(b){return F(API+'/api/essai/access',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(b),credentials:'omit'}).then(r=>r.json().then(j=>({s:r.status,j})))}
  function ui(){
    const st=document.createElement('style');
    st.textContent='#essai-band{position:fixed;top:0;left:0;right:0;z-index:2147483000;background:#1c1917;color:#fff;font:600 12px/26px system-ui,sans-serif;text-align:center;letter-spacing:.04em;text-transform:uppercase}body{padding-top:26px}#essai-gate{position:fixed;inset:0;z-index:2147483001;background:#f5efe6;display:flex;align-items:center;justify-content:center;padding:24px;font-family:system-ui,sans-serif}#essai-gate form{max-width:320px;width:100%;text-align:center;color:#1c1917}#essai-gate h1{font:600 20px/1.3 Georgia,serif;margin:0 0 8px}#essai-gate p{margin:0 0 16px;font-size:14px;color:#57534e}#essai-gate input{width:100%;box-sizing:border-box;font-size:22px;text-align:center;letter-spacing:.4em;padding:12px;border:1px solid #a8a29e;border-radius:3px;background:#fff}#essai-gate button{margin-top:12px;width:100%;padding:12px;border:0;border-radius:3px;background:#b4532a;color:#fff;font-size:15px}#essai-gate .e{color:#b91c1c;min-height:18px;margin-top:8px;font-size:13px}';
    document.head.appendChild(st);
    const bd=document.createElement('div');bd.id='essai-band';bd.textContent='Site de test · réservations fictives, aucun paiement';document.body.appendChild(bd);const hd=document.querySelector('header.top');if(hd&&/fixed|sticky/.test(getComputedStyle(hd).position))hd.style.top='26px';
    function gate(){
      const g=document.createElement('div');g.id='essai-gate';
      g.innerHTML='<form><h1>Site de test</h1><p>Réservé à l’équipe Sabor Voyage. Saisissez le code d’accès.</p><input type="password" inputmode="numeric" autocomplete="off" maxlength="8" aria-label="Code d’accès"><button>Entrer</button><div class="e" role="alert"></div></form>';
      document.body.appendChild(g);const f=g.querySelector('form'),i=g.querySelector('input'),e=g.querySelector('.e');i.focus();
      f.onsubmit=function(ev){ev.preventDefault();e.textContent='';post({pin:i.value}).then(r=>{if(r.j&&r.j.ok&&r.j.key){try{localStorage.setItem(K,r.j.key)}catch(x){}g.remove()}else{e.textContent=r.s===429?'Trop d’essais, réessayez plus tard.':'Code incorrect.';i.value='';i.focus()}}).catch(()=>{e.textContent='Connexion impossible.'})}}
    let k=null;try{k=localStorage.getItem(K)}catch(x){}
    if(!k)gate();else post({key:k}).then(r=>{if(!(r.j&&r.j.ok)){try{localStorage.removeItem(K)}catch(x){}gate()}}).catch(()=>{});
  }
  if(document.body)ui();else document.addEventListener('DOMContentLoaded',ui);
})()}

const S=window.Store={state:'wait',live:false};
function norm(){
  SV.acc.forEach(r=>{r.units=r.units||[];const ps=r.units.map(u=>+u.p||0).filter(Boolean);r.from=ps.length?Math.min(...ps):0;
    const all=r.units.flatMap(u=>u.ph||[]);if(!r.cover||!all.includes(r.cover))r.cover=all[0]||'';
    r.units.forEach((u,i)=>{u.ph=u.ph||[];if(!u.id)u.id='u'+(i+1)})});
  SV.exc.forEach(x=>{x.ph=x.ph||[];x.prog=x.prog||[]});
  SV.fleet.forEach(f=>{f.seats=+f.seats||3;f.bags=+f.bags||f.seats});SV.loc=SV.loc||[];SV.tarif=SV.tarif||[];SV.cal=SV.cal||{};SV.px=SV.px||{};SV.sg=SV.sg||[];SV.rev=SV.rev||[];
  /* même « à partir de » partout (cartes, fiche, carte des logements) : la nuit libre la moins chère du mois */
  if(window.Avail&&window.PX)SV.acc.forEach(r=>{r.from=Avail.from(r).p||r.from});
}
['acc','exc','fleet'].forEach(k=>SV[k].forEach((x,i)=>{if(x.o==null)x.o=i}));
/* ofertas flash : la última lista conocida se muestra al instante (el catálogo tarda hasta ~1 s o puede fallar) ; flash.js ignora las ya caducadas */
const FK='sv-flash';
try{const c=JSON.parse(localStorage.getItem(FK)||'null');if(c&&Array.isArray(c.f)&&Date.now()-c.t<432e5)SV.flash=c.f}catch(e){}
norm();
let t=0;
function emit(){clearTimeout(t);t=setTimeout(()=>{norm();dispatchEvent(new CustomEvent('sv:data'))},40)}
S.emit=emit;
function load(n){fetch(API+'/api/catalogue',{credentials:'omit'}).then(r=>r.ok?r.json():Promise.reject()).then(d=>{
  /* solo se acepta si trae contenido: una base vacia no debe borrar la web */
  if(!d||!Array.isArray(d.acc)||!d.acc.length)throw 0;
  ['acc','exc','fleet','loc','tarif'].forEach(k=>{if(Array.isArray(d[k])&&(d[k].length||k==='loc'))SV[k]=d[k]});
  if(d.txt&&typeof d.txt==='object')SV.txt=d.txt;
  if(d.site&&typeof d.site==='object')SV.site={...SV.site,...d.site};
  SV.cal=d.cal&&!Array.isArray(d.cal)?d.cal:{};
  SV.px=d.px&&!Array.isArray(d.px)?d.px:{};
  SV.sg=Array.isArray(d.sg)?d.sg:[];
  SV.rev=Array.isArray(d.rev)?d.rev:[];
  SV.crew=Array.isArray(d.crew)?d.crew:[];   /* page Équipe (crew.js) */
  SV.rent=d.rent&&!Array.isArray(d.rent)?d.rent:null;   /* location de voitures (rent.js) */
  SV.flash=Array.isArray(d.flash)?d.flash:[];   /* ofertas flash (flash.js) */
  try{localStorage.setItem(FK,JSON.stringify({t:Date.now(),f:SV.flash}))}catch(e){}
  S.live=true;S.state='ok';emit();
}).catch(()=>{S.state='off';if(n<3)setTimeout(()=>load(n+1),3000*(n+1))})}
load(0);
})();
