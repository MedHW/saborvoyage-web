/* Code promotionnel : le site vérifie le code auprès du serveur (qui décide seul), puis affiche la remise.
   Le montant réellement débité est recalculé par le serveur au moment de réserver. */
(function(){
const esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const API=()=>window.SV_API||'https://admin.saborvoyage.com';
const MIN_PAY=1000;
const S={typed:'',ok:false,code:'',type:'',value:0,scope:[],kind:'',full:false,msg:'',busy:false};
let bind=null;
/* Le code appliqué survit au retour en arrière, au rechargement et à un paiement refusé ou abandonné.
   Il ne disparaît que si la personne le retire, si le serveur le refuse, ou une fois le paiement confirmé. */
const KEY='sv-promo',ST=['ok','code','type','value','scope','kind','full'];
function save(){try{if(S.ok)sessionStorage.setItem(KEY,JSON.stringify(ST.reduce((o,k)=>(o[k]=S[k],o),{})));else sessionStorage.removeItem(KEY)}catch(e){}}
function load(){try{const j=JSON.parse(sessionStorage.getItem(KEY)||'null');if(j&&j.ok&&j.code)Object.assign(S,j)}catch(e){}}
const norm=v=>String(v||'').toUpperCase().replace(/[^A-Z0-9]/g,'').slice(0,16);
const show=c=>c;
load();
/* Lien partenaire (QR) : saborvoyage.com/?promo=CODE. Le code est gardé le temps de la visite, puis appliqué
   à l'ouverture du bloc de réservation ; le serveur le vérifie comme s'il avait été saisi. */
const PRE='sv-promo-pre';
try{const q=new URLSearchParams(location.search).get('promo'),c=norm(q);if(c.length>=4&&!S.ok)sessionStorage.setItem(PRE,c)}catch(e){}
/* remise en dirhams pour un total en dirhams (mêmes arrondis que le serveur : au centime, moitié vers le haut) */
/* code « paiement total seulement » : sans effet si le client choisit l'acompte (le serveur refuse aussi) */
function blocked(pay){return !!(S.ok&&S.full&&pay==='dep')}
function disc(total,kind,pay){
  if(!S.ok||total==null||S.kind!==kind||S.scope.indexOf(kind)<0||blocked(pay))return 0;
  const c=Math.round(total*100);
  const d=S.type==='pct'?Math.round(c*S.value/100):Math.min(S.value,c);
  return Math.max(0,Math.min(d,c-MIN_PAY))/100;
}
function reset(){S.ok=false;S.code='';S.msg='';S.kind='';save()}
/* paiement confirmé : le code est consommé, on l'oublie */
function done(){reset();S.typed=''}
function offer(){return S.type==='pct'?S.value+' %':(S.value/100)+' MAD'}
function html(kind,pay){
  const on=S.ok&&S.kind===kind,bl=on&&blocked(pay);
  return '<div class="k-promo" data-promo><label class="k-pl" for="k-promo-in">Code promo <small>(facultatif)</small></label>'+
   '<div class="k-pr"><input id="k-promo-in" data-promo-in maxlength="24" autocomplete="off" autocapitalize="characters" spellcheck="false" inputmode="text" placeholder="" value="'+esc(on?show(S.code):S.typed)+'"'+(on?' readonly':'')+'>'+
   (on?'<button type="button" class="k-pb ghost" data-promo-off>Retirer</button>':'<button type="button" class="k-pb" data-promo-go'+(S.busy?' disabled':'')+'>Appliquer</button>')+'</div>'+
   '<p class="k-pm'+(bl?' bad':on?' ok':S.msg?' bad':'')+'" role="status">'+(bl?'Ce code n\'est valable que si vous payez tout maintenant. Choisissez « Tout payer maintenant ».':on&&S.type==='test'?'Mode essai : réservation de test, sans paiement.':on?'Code appliqué : −'+esc(offer())+' <small>(conservé jusqu\'au paiement)</small>'+(S.full?'<small>Valable avec le paiement total.</small>':''):esc(S.msg))+'</p></div>';
}
/* Appelé par la page qui affiche le bloc : où lire l'e-mail, quel type de réservation, comment redessiner */
function attach(o){
  bind=o;
  let c='';try{c=S.ok?'':sessionStorage.getItem(PRE)||''}catch(e){}
  if(c){try{sessionStorage.removeItem(PRE)}catch(e){}S.typed=c;setTimeout(()=>{if(bind===o)check()},60)}
}
function check(){
  if(!bind||S.busy)return;
  const root=document.querySelector('[data-promo]'),inp=root&&root.querySelector('[data-promo-in]');if(!inp)return;
  const code=norm(inp.value);S.typed=inp.value;
  if(code.length<4){S.msg='Saisissez votre code en entier.';bind.redraw();return}
  const email=(bind.email()||'').trim();
  S.busy=true;S.msg='';bind.redraw();
  fetch(API()+'/api/promo/check',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(Object.assign({code,kind:bind.kind,email,item:bind.item||''},bind.extra?bind.extra():{})),credentials:'omit'})
   .then(r=>r.json().then(j=>({ok:r.ok,j}),()=>({ok:false,j:{}})))
   .then(r=>{
     S.busy=false;
     if(r.ok&&r.j.ok){Object.assign(S,{ok:true,code,type:r.j.type,value:r.j.value,scope:r.j.scope||[],full:!!r.j.full_only,kind:bind.kind,msg:'',typed:''});save()}
     else{reset();S.msg=r.j.error||'Ce code n\'est pas valable ou a déjà été utilisé.'}
     bind.redraw();
   }).catch(()=>{S.busy=false;reset();S.msg='Impossible de vérifier le code pour le moment. Réessayez.';bind.redraw()});
}
document.addEventListener('click',e=>{
  if(e.target.closest('[data-promo-go]')){e.preventDefault();check()}
  else if(e.target.closest('[data-promo-off]')){e.preventDefault();reset();S.typed='';if(bind)bind.redraw()}
});
document.addEventListener('keydown',e=>{if(e.key==='Enter'&&e.target.matches&&e.target.matches('[data-promo-in]')){e.preventDefault();check()}});
document.addEventListener('input',e=>{if(e.target.matches&&e.target.matches('[data-promo-in]'))S.typed=e.target.value});
/* code à envoyer avec la réservation, et garde-fou si la personne a saisi un code sans l'appliquer */
const code=kind=>(S.ok&&S.kind===kind)?S.code:'';
const unapplied=()=>{const i=document.querySelector('[data-promo-in]');return !!(i&&!i.readOnly&&norm(i.value).length>0&&!S.ok)};
window.Promo={done,html,attach,disc,code,unapplied,reset,blocked,state:S,show};
})();
