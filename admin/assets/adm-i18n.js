/* Langue de l'administration : français (par défaut), anglais, espagnol.
   L'admin est écrit en français. En EN/ES, chaque texte affiché est remplacé par sa traduction
   (dictionnaire adm-dict.js + règles pour les textes avec des nombres). Un texte sans traduction reste en français :
   ajoutez-le dans adm-dict.js. La langue est mémorisée dans le cookie « adm_lang » ; elle ne change ni les e-mails ni les factures des clients. */
(()=>{
const M=document.cookie.match(/(?:^|; )adm_lang=(fr|en|es)/),L=M?M[1]:'fr',X={en:0,es:1}[L];
document.documentElement.lang=L;
const D=new Map(),P=[],TN=new WeakMap(),AT=new WeakMap();
const norm=s=>String(s).replace(/\s+/g,' ').trim();
function add(o){for(const k in o)D.set(norm(k),o[k])}
function rule(re,f){P.push([re,f])}
function t(s){
  const k=norm(s);if(!k||L==='fr')return s;
  const v=D.get(k);if(v&&v[X]!=null)return v[X];
  for(const [re,f] of P){const r=re.exec(k);if(r){const o=f(r,t);if(o&&o[X]!=null)return o[X]}}
  if(k.includes(' · ')){const p=k.split(' · '),q=p.map(t);if(q.some((x,i)=>x!==p[i]))return q.join(' · ')}
  return s}
function tx(s){if(L==='fr')return s;const k=norm(s);if(!k)return s;const o=t(k);if(o===k)return s;return s.match(/^\s*/)[0]+o+s.match(/\s*$/)[0]}
const ATTR=['placeholder','aria-label','title','alt','value'];
const SKIP='script,style,textarea,[translate=no],.notranslate,#st,.mail-prev,.bu-prev,iframe,pre,code';
function setText(n){const m=TN.get(n),src=m&&n.data===m.out?m.src:n.data,o=tx(src);if(o!==n.data){n.data=o;TN.set(n,{src,out:o})}}
function el(e){
  for(const a of ATTR){
    if(a==='value'&&!(e.tagName==='INPUT'&&/^(submit|button)$/.test(e.type)))continue;
    const v=e.getAttribute(a);if(!v)continue;
    let m=AT.get(e);const p=m&&m[a],src=p&&v===p.out?p.src:v,o=tx(src);
    if(o!==v){e.setAttribute(a,o);if(!m)AT.set(e,m={});m[a]={src,out:o}}}}
function walk(root){
  if(root.nodeType===3){const pe=root.parentElement;if(pe&&!pe.closest(SKIP))setText(root);return}
  if(root.nodeType!==1||root.closest(SKIP))return;
  el(root);root.querySelectorAll('[placeholder],[aria-label],[title],[alt],input[type=submit],input[type=button]').forEach(e=>{if(!e.closest(SKIP))el(e)});
  const w=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let n;
  while(n=w.nextNode()){const pe=n.parentElement;if(pe&&pe.closest(SKIP))continue;setText(n)}}
function start(){
  if(L==='fr')return;
  walk(document.body);
  new MutationObserver(ms=>{for(const mu of ms){
    if(mu.type==='childList')mu.addedNodes.forEach(walk);
    else if(mu.type==='characterData')walk(mu.target);
    else if(mu.type==='attributes')el(mu.target)}})
   .observe(document.body,{childList:true,subtree:true,characterData:true,attributes:true,attributeFilter:['placeholder','aria-label','title','alt']});
  const ti=document.querySelector('title');if(ti)ti.textContent=t(ti.textContent)}
/* sélecteur : à droite du logo, très discret ; flottant sur la page de connexion */
function switcher(){
  if(document.querySelector('.adm-lang'))return;
  const names={fr:['FR','Français'],en:['EN','English'],es:['ES','Español']};
  const h='<div class="adm-lang notranslate" role="group" aria-label="Langue">'+['fr','en','es'].map(l=>'<button type="button" data-l="'+l+'" title="'+names[l][1]+'"'+(l===L?' aria-pressed="true"':'')+'>'+names[l][0]+'</button>').join('')+'</div>';
  const br=document.querySelector('.sv-top .brand');
  if(br)br.insertAdjacentHTML('afterend',h);
  else document.body.insertAdjacentHTML('beforeend','<div class="adm-lang-f">'+h+'</div>');
  document.querySelectorAll('.adm-lang button').forEach(b=>b.onclick=()=>{
    document.cookie='adm_lang='+b.dataset.l+'; path=/; max-age=31536000; samesite=lax'+(location.protocol==='https:'?'; secure':'');
    location.reload()})}
window.ADM={L,t,add,rule};
/* menu latéral : ordre alphabétique dans la langue active (Accueil toujours en premier) */
function sortNav(){
  const c=new Intl.Collator(L,{sensitivity:'base'});
  document.querySelectorAll('#nv .g').forEach(g=>{
    const items=[...g.children].filter(e=>e.tagName==='A'&&!e.classList.contains('out'));
    const out=g.querySelector('.out');
    items.sort((a,b)=>(a.getAttribute('href')==='/'?-1:b.getAttribute('href')==='/'?1:c.compare(a.textContent.trim(),b.textContent.trim())));
    items.forEach(e=>out?g.insertBefore(e,out):g.appendChild(e))})}
const go=()=>{switcher();start();sortNav()};
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',go);else go();
})();
