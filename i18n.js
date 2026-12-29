/* Langues du site : français (/), anglais (/en/), espagnol (/es/), arabe (/ar/, de droite à gauche),
   allemand (/de/), russe (/ru/), chinois (/zh/), japonais (/ja/) et coréen (/ko/).
   Le site est écrit en français. En /en/ et /es/, chaque texte affiché est remplacé par sa traduction
   (dictionnaire i18n-dict.js + règles ci-dessous pour les textes avec des nombres ou des noms).
   Un texte sans traduction reste en français : ajoutez-le dans i18n-dict.js (voir GUIA_PARA_IA.md).
   Allemand, russe, chinois, japonais et coréen : un fichier par langue (i18n-de.js…) et les règles de i18n-x.js ;
   un texte absent de ces fichiers s'affiche en anglais. */
(()=>{
const XL=['de','ru','zh','ja','ko'],ALL=['fr','en','es','de','ru','ar','zh','ja','ko'];
const m=location.pathname.match(/^\/(en|es|ar|de|ru|zh|ja|ko)(\/|$)/),L=m?m[1]:'fr',X=XL.includes(L);
const LOC={fr:'fr-FR',en:'en-GB',es:'es-ES',ar:'ar-MA-u-nu-latn',de:'de-DE',ru:'ru-RU',zh:'zh-CN',ja:'ja-JP',ko:'ko-KR'}[L],XI={en:0,es:1,ar:2}[L]??(X?0:1);
document.documentElement.lang=L;
if(L==='ar'){document.documentElement.dir='rtl';document.documentElement.classList.add('rtl')}
const D=new Map(),P=[],PA=[],DX=new Map(),PX=[],OV=new Map(),TN=new WeakMap();let on=false;
/* texte français d'origine de chaque noeud déjà remplacé : permet de réappliquer quand les textes modifiés arrivent après la traduction */
function setText(n){const m=TN.get(n),src=m&&n.data===m.out?m.src:n.data,o=tx(src);if(o!==n.data){n.data=o;TN.set(n,{src,out:o})}}
const norm=s=>String(s).replace(/\s+/g,' ').trim();
function add(o){for(const k in o)D.set(norm(k),o[k])}
/* règle : expression régulière sur le texte français → fonction (m, t) qui renvoie [anglais, espagnol] */
function rule(re,f){P.push([re,f])}
/* arabe : le dictionnaire donne [en, es, ar] ; addAr ajoute la 3e langue, ruleAr une règle qui renvoie directement le texte arabe */
function addAr(o){for(const k in o){const n=norm(k),v=D.get(n)||[];v[2]=o[k];D.set(n,v)}}
function ruleAr(re,f){PA.push([re,f])}
/* allemand, russe, chinois, japonais, coréen : addX ajoute les phrases de la langue affichée, ruleX une règle qui renvoie directement le texte */
function addX(o){for(const k in o)DX.set(norm(k),o[k])}
function ruleX(re,f){PX.push([re,f])}
function t(s){
  if(s==null)return s;
  const k=norm(s);if(!k)return s;
  /* textes modifiés depuis l'administration : prioritaires, dans toutes les langues */
  const ov=OV.get(k);if(ov&&ov[L])return ov[L];
  if(L==='fr')return s;
  if(X){const x=DX.get(k);if(x!=null)return x;
    for(const [re,f] of PX){const r=re.exec(k);if(r){const o=f(r,t);if(o)return o}}
    /* sinon : l'anglais */
    if(ov&&ov.en)return ov.en}
  const v=D.get(k);if(v&&v[XI]!=null)return v[XI];
  if(L==='ar'){for(const [re,f] of PA){const r=re.exec(k);if(r){const o=f(r,t);if(o)return o}}}
  else for(const [re,f] of P){const r=re.exec(k);if(r){const o=f(r,t);if(o&&o[XI]!=null)return o[XI]}}
  if(k.includes(' · ')){const p=k.split(' · '),q=p.map(t);if(q.some((x,i)=>x!==p[i]))return q.join(' · ')}
  return s}
/* textes de la page : on garde les espaces autour */
function tx(s){if(L==='fr'&&!OV.size)return s;const k=norm(s);if(!k)return s;const o=t(k);if(o===k)return s;return s.match(/^\s*/)[0]+o+s.match(/\s*$/)[0]}
const ATTR=['placeholder','aria-label','title','alt'];
const SKIP='script,style,textarea,[translate=no],.notranslate';
const AT=new WeakMap();
function el(e){let m=AT.get(e);for(const a of ATTR){const v=e.getAttribute(a);if(!v)continue;const p=m&&m[a],src=p&&v===p.out?p.src:v,o=tx(src);if(o!==v){e.setAttribute(a,o);if(!m)AT.set(e,m={});m[a]={src,out:o}}}}
function walk(root){
  if(root.nodeType===3){const pe=root.parentElement;if(pe&&!pe.closest(SKIP))setText(root);return}
  if(root.nodeType!==1||root.closest(SKIP))return;
  el(root);root.querySelectorAll('['+ATTR.join('],[')+']').forEach(e=>{if(!e.closest(SKIP))el(e)});
  const w=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let n;
  while(n=w.nextNode()){const pe=n.parentElement;if(pe&&pe.closest(SKIP))continue;setText(n)}}
function start(){
  if(on||(L==='fr'&&!OV.size))return;on=true;
  walk(document.body);
  new MutationObserver(ms=>{for(const mu of ms){
    if(mu.type==='childList')mu.addedNodes.forEach(walk);
    else if(mu.type==='characterData')walk(mu.target);
    else if(mu.type==='attributes')el(mu.target)}})
   .observe(document.body,{childList:true,subtree:true,characterData:true,attributes:true,attributeFilter:ATTR});
  const ti=document.querySelector('title');if(ti)ti.textContent=t(ti.textContent)}
/* sélecteur de langue : même page, même ancre */
function url(l){const p=location.pathname.replace(/^\/(en|es|ar|de|ru|zh|ja|ko)(?=\/|$)/,'')||'/';return (l==='fr'?'':'/'+l)+p+location.search}
function switcher(){
  const names={fr:'Français',en:'English',es:'Español',de:'Deutsch',ru:'Русский',ar:'العربية',zh:'中文',ja:'日本語',ko:'한국어'};
  const code=l=>({ar:'عربية',zh:'中文',ja:'日本語',ko:'한국어'})[l]||l.toUpperCase();
  const G='<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/></svg>';
  const C='<svg class="lg-c" viewBox="0 0 12 12" width="10" height="10" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M2 4l4 4 4-4"/></svg>';
  const h='<div class="lang notranslate"><button type="button" class="lg-b" aria-haspopup="true" aria-expanded="false" aria-controls="lg-m" aria-label="Langue : '+names[L]+'">'+G+'<span>'+code(L)+'</span>'+C+'</button><ul class="lg-m" id="lg-m" hidden>'+ALL.map(l=>'<li><a href="'+url(l)+'" hreflang="'+l+'" lang="'+l+'"'+(l===L?' aria-current="true"':'')+'>'+names[l]+'</a></li>').join('')+'</ul></div>';
  const top=document.querySelector('.top .wrap');if(top)top.insertAdjacentHTML('beforeend',h);
  const upd=()=>document.querySelectorAll('.lang a').forEach(a=>a.href=url(a.getAttribute('hreflang')));
  addEventListener('sv:nav',upd);addEventListener('popstate',upd);
  const box=()=>document.querySelector('.lang'),btn=()=>document.querySelector('.lg-b'),menu=()=>document.querySelector('.lg-m');
  const shut=f=>{const m=menu(),b=btn();if(!m||m.hidden)return;m.hidden=true;b.setAttribute('aria-expanded','false');if(f)b.focus()};
  const open=f=>{const m=menu(),b=btn();m.hidden=false;b.setAttribute('aria-expanded','true');if(f)(m.querySelector('[aria-current]')||m.querySelector('a')).focus()};
  document.addEventListener('click',e=>{const b=e.target.closest('.lg-b');if(b){menu().hidden?open():shut();return}if(!e.target.closest('.lg-m'))shut()});
  document.addEventListener('keydown',e=>{const m=menu();if(!m)return;const inb=e.target.closest&&e.target.closest('.lg-b'),inm=e.target.closest&&e.target.closest('.lg-m');
   if(e.key==='Escape'&&!m.hidden){shut(true);return}
   if(inb&&(e.key==='ArrowDown'||e.key==='ArrowUp')){e.preventDefault();open(true);return}
   if(inm&&(e.key==='ArrowDown'||e.key==='ArrowUp')){e.preventDefault();const l=[...m.querySelectorAll('a')],i=l.indexOf(document.activeElement)+(e.key==='ArrowDown'?1:-1);l[(i+l.length)%l.length].focus()}
   if(e.key==='Tab'&&inm&&!m.hidden){setTimeout(()=>{if(!m.contains(document.activeElement))shut()},0)}});
  document.addEventListener('click',e=>{const a=e.target.closest('.lang a');if(a){try{localStorage.setItem('sv-lang',a.getAttribute('hreflang'))}catch(_){}}})}
function setOverrides(o){OV.clear();for(const k in(o||{}))OV.set(norm(k),o[k]);if(document.body){if(on)walk(document.body);else start()}}
addEventListener('sv:data',()=>{if(window.SV&&SV.txt&&SV.txt.o)setOverrides(SV.txt.o)});
window.I18N={L,LOC,X,ALL,t,add,rule,addAr,ruleAr,addX,ruleX,setOverrides};
/* après le dictionnaire et le premier affichage (scripts en fin de page) */
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',()=>{switcher();start()});else{switcher();start()}
})();
