/* Langues du site : français (/), anglais (/en/), espagnol (/es/).
   Le site est écrit en français. En /en/ et /es/, chaque texte affiché est remplacé par sa traduction
   (dictionnaire i18n-dict.js + règles ci-dessous pour les textes avec des nombres ou des noms).
   Un texte sans traduction reste en français : ajoutez-le dans i18n-dict.js (voir GUIA_PARA_IA.md). */
(()=>{
const m=location.pathname.match(/^\/(en|es)(\/|$)/),L=m?m[1]:'fr';
const LOC={fr:'fr-FR',en:'en-GB',es:'es-ES'}[L],X=L==='en'?0:1;
document.documentElement.lang=L;
const D=new Map(),P=[];
const norm=s=>String(s).replace(/\s+/g,' ').trim();
function add(o){for(const k in o)D.set(norm(k),o[k])}
/* règle : expression régulière sur le texte français → fonction (m, t) qui renvoie [anglais, espagnol] */
function rule(re,f){P.push([re,f])}
function t(s){
  if(L==='fr'||s==null)return s;
  const k=norm(s);if(!k)return s;
  const v=D.get(k);if(v&&v[X]!=null)return v[X];
  for(const [re,f] of P){const r=re.exec(k);if(r){const o=f(r,t);if(o&&o[X]!=null)return o[X]}}
  if(k.includes(' · ')){const p=k.split(' · '),q=p.map(t);if(q.some((x,i)=>x!==p[i]))return q.join(' · ')}
  return s}
/* textes de la page : on garde les espaces autour */
function tx(s){if(L==='fr')return s;const k=norm(s);if(!k)return s;const o=t(k);if(o===k)return s;return s.match(/^\s*/)[0]+o+s.match(/\s*$/)[0]}
const ATTR=['placeholder','aria-label','title','alt'];
const SKIP='script,style,textarea,[translate=no],.notranslate';
function el(e){for(const a of ATTR){const v=e.getAttribute(a);if(v){const o=tx(v);if(o!==v)e.setAttribute(a,o)}}}
function walk(root){
  if(root.nodeType===3){const pe=root.parentElement;if(pe&&!pe.closest(SKIP)){const o=tx(root.data);if(o!==root.data)root.data=o}return}
  if(root.nodeType!==1||root.closest(SKIP))return;
  el(root);root.querySelectorAll('['+ATTR.join('],[')+']').forEach(e=>{if(!e.closest(SKIP))el(e)});
  const w=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let n;
  while(n=w.nextNode()){const pe=n.parentElement;if(pe&&pe.closest(SKIP))continue;const o=tx(n.data);if(o!==n.data)n.data=o}}
function start(){
  if(L==='fr')return;
  walk(document.body);
  new MutationObserver(ms=>{for(const mu of ms){
    if(mu.type==='childList')mu.addedNodes.forEach(walk);
    else if(mu.type==='characterData')walk(mu.target);
    else if(mu.type==='attributes')el(mu.target)}})
   .observe(document.body,{childList:true,subtree:true,characterData:true,attributes:true,attributeFilter:ATTR});
  const ti=document.querySelector('title');if(ti)ti.textContent=t(ti.textContent)}
/* sélecteur de langue : même page, même ancre */
function url(l){return (l==='fr'?'/':'/'+l+'/')+location.search+location.hash}
function switcher(){
  const names={fr:'Français',en:'English',es:'Español'};
  const h='<div class="lang notranslate" role="group" aria-label="Langue"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/></svg>'+['fr','en','es'].map(l=>'<a href="'+url(l)+'" hreflang="'+l+'" lang="'+l+'" title="'+names[l]+'"'+(l===L?' aria-current="true"':'')+'>'+l.toUpperCase()+'</a>').join('')+'</div>';
  const call=document.getElementById('call');if(call)call.insertAdjacentHTML('beforebegin',h);
  const upd=()=>document.querySelectorAll('.lang a').forEach(a=>a.href=url(a.getAttribute('hreflang')));
  addEventListener('hashchange',upd);
  document.addEventListener('click',e=>{const a=e.target.closest('.lang a');if(a){try{localStorage.setItem('sv-lang',a.getAttribute('hreflang'))}catch(_){}}})}
window.I18N={L,LOC,t,add,rule};
/* après le dictionnaire et le premier affichage (scripts en fin de page) */
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',()=>{switcher();start()});else{switcher();start()}
})();
