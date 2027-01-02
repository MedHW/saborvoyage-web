/* Page « Équipe » (/equipe) : les personnes saisies dans l'administration, onglet « Page Équipe ». Une personne masquée n'arrive jamais jusqu'ici.
   Sans personne affichée, ni le lien du menu ni le bandeau de l'accueil n'apparaissent. */
(function(){
const {esc,img}=K;
const LG={fr:['fr','Français'],en:['gb','Anglais'],ar:['sa','Arabe'],es:['es','Espagnol'],de:['de','Allemand'],it:['it','Italien'],pt:['pt','Portugais'],nl:['nl','Néerlandais'],ru:['ru','Russe'],zh:['cn','Chinois'],ja:['jp','Japonais'],ko:['kr','Coréen']};
const LV={diamant:'Guide-chauffeur Diamant',or:'Guide-chauffeur Or',argent:'Guide-chauffeur Argent',bronze:'Guide-chauffeur Bronze'};
const GEM='<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-linejoin="round"><path d="M7 4h10l4 5.500L12 21 3 9.500z" fill="currentColor" fill-opacity=".18" stroke-width="1.5"/><path d="M3 9.500h18M9 9.500 12 21l3-11.500L12 4z" stroke-width="1.1"/></svg>';
const NOPH='<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.1"><circle cx="12" cy="9" r="3.6"/><path d="M4.500 21a7.500 7.500 0 0 1 15 0"/></svg>';
const L=()=>Array.isArray(SV.crew)?SV.crew:[];
/* avant la réponse du serveur, le menu reprend ce qu'il montrait à la dernière visite (oui ou non, jamais les fiches) */
const KEY='sv-crew';
function any(){if(Array.isArray(SV.crew))return SV.crew.length>0;try{return localStorage.getItem(KEY)==='1'}catch(e){return false}}
function nav(){
  const on=any();document.querySelectorAll('.nav a[data-t=equipe]').forEach(a=>a.hidden=!on);
  if(Array.isArray(SV.crew))try{on?localStorage.setItem(KEY,'1'):localStorage.removeItem(KEY)}catch(e){}
}
function card(x){
  const n=[x.fn,x.ln].filter(Boolean).join(' '),l=(x.l||[]).filter(k=>LG[k]);
  return '<li><div class="cw-ph'+(x.ph?'':' no')+'">'+(x.ph?'<img class="notranslate" src="'+esc(img(x.ph))+'" alt="'+esc(n)+'" loading="lazy" decoding="async">':NOPH)+'</div>'+
   (LV[x.lv]?'<p class="cw-lv '+x.lv+'">'+GEM+'<span>'+LV[x.lv]+'</span></p>':'')+
   '<div class="cw-n"><h2 class="notranslate">'+esc(n)+'</h2>'+(+x.age?'<span>'+(+x.age)+' ans</span>':'')+'</div>'+
   (l.length?'<div class="cw-l">'+l.map(k=>'<img src="img/flags/'+LG[k][0]+'.svg" alt="'+LG[k][1]+'" title="'+LG[k][1]+'" width="26" height="19" loading="lazy">').join('')+'</div>':'')+'</li>';
}
function page(V){
  const a=L(),wait=!Array.isArray(SV.crew)&&Store.state==='wait';
  V.innerHTML='<div class="wrap cw"><div class="cw-h"><p class="notranslate">Sabor Voyage Team</p><h1>L\'équipe qui vous conduit</h1><p>Des guides-chauffeurs de chez nous, qui parlent votre langue et connaissent chaque route.</p></div>'+
   (a.length?'<ul class="cw-g">'+a.map(card).join('')+'</ul>':wait?'<div class="cw-w" aria-hidden="true"></div>':'<p class="cw-e">Les portraits de l\'équipe arrivent bientôt.</p>')+'</div>';
}
/* accueil : sur téléphone le menu du haut n'existe pas, ce bandeau mène à la page */
function band(){return L().length?'<section class="band"><div class="wrap"><div class="far rv"><p><b style="display:block">L\'équipe qui vous conduit</b>Des visages, des langues, un pays qu\'ils connaissent par cœur.</p><a class="btn" href="/equipe">Voir l\'équipe</a></div></div></section>':''}
window.Crew={any,nav,page,band};
})();
