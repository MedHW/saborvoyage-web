/* Pestana «Textes» : cualquier texto de la web publica, en FR / EN / ES.
   La lista sale del diccionario de la web (i18n-dict.js). Lo que se cambia aqui se guarda como «texto modificado»
   (documento txt) y la web publica lo aplica encima del texto original, sin tocar el codigo. */
(function(){
const norm=s=>String(s).replace(/\s+/g,' ').trim();
const esc=s=>String(s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const DICT=new Map();let ready=false,bound=false;
/* se carga el diccionario con un I18N de mentira que solo recoge las claves */
window.I18N={add(o){for(const k in o)DICT.set(norm(k),o[k])},rule(){}};
const sc=document.createElement('script');sc.src='/api/i18n-dict.js';
sc.onload=sc.onerror=()=>{ready=true;const r=document.getElementById('adm');if(r&&r.querySelector('#tx-list'))TX.paint(r)};
document.head.appendChild(sc);
const LANGS=[['fr','Français'],['en','English'],['es','Español']];
const PER=25;
const st={q:'',page:0,pend:{}};   // pend[clave][lang] = texto escrito, aun sin guardar
const cur=()=>((window.SV&&SV.txt&&SV.txt.o)||{});
const def=(k,l)=>l==='fr'?k:((DICT.get(k)||[])[l==='en'?0:1]||'');
const eff=(k,l)=>{const p=st.pend[k];if(p&&l in p)return p[l];const o=cur()[k];return o&&o[l]!=null&&o[l]!==''?o[l]:def(k,l)};
const changed=k=>LANGS.some(([l])=>eff(k,l)!==def(k,l));
function rows(){
  const q=st.q.toLowerCase();
  return [...DICT.keys()].filter(k=>!q||k.toLowerCase().includes(q)||LANGS.some(([l])=>eff(k,l).toLowerCase().includes(q)));
}
function view(){
  return '<div class="sv-head"><h2>Textes du site</h2></div>'+
   '<p class="sv-hint">Modifiez ici n\'importe quel texte de la page publique, en français, anglais et espagnol. Le titre en gris est le texte d\'origine : un texte changé ici est remplacé partout où il apparaît. Laissez un champ tel quel pour garder le texte d\'origine.</p>'+
   '<div class="tx-bar"><input id="tx-q" type="search" placeholder="Chercher un texte…" value="'+esc(st.q)+'" aria-label="Chercher"><button class="sv-btn" data-tx="save">Enregistrer</button></div>'+
   '<div id="tx-list"></div>';
}
function paint(root){
  bind(root);
  const box=root.querySelector('#tx-list');if(!box)return;
  if(!ready){box.innerHTML='<p class="sv-hint">Chargement des textes…</p>';return}
  const all=rows(),n=Math.max(1,Math.ceil(all.length/PER));st.page=Math.min(st.page,n-1);
  const part=all.slice(st.page*PER,st.page*PER+PER);
  const edit=!window.Store||Store.canEdit;
  box.innerHTML=(all.length?'':'<p class="sv-hint">Aucun texte trouvé.</p>')+part.map(k=>{
    const mod=changed(k);
    return '<div class="tx-row'+(mod?' mod':'')+'" data-k="'+esc(k)+'"><div class="tx-orig">'+esc(k.length>140?k.slice(0,140)+'…':k)+(mod?' <button class="sv-txt" data-tx="reset">Rétablir</button>':'')+'</div>'+
      LANGS.map(([l,name])=>{const v=eff(k,l),long=v.length>70||k.length>70;
        return '<label class="sv-f"><span>'+name+'</span>'+(long?'<textarea rows="3" data-l="'+l+'"'+(edit?'':' disabled')+'>'+esc(v)+'</textarea>':'<input data-l="'+l+'" value="'+esc(v)+'"'+(edit?'':' disabled')+'>')+'</label>'}).join('')+'</div>'}).join('')+
    '<div class="tx-pg"><button class="sv-btn ghost" data-tx="prev"'+(st.page?'':' disabled')+'>← Précédent</button><span>'+(st.page+1)+' / '+n+' · '+all.length+' textes</span><button class="sv-btn ghost" data-tx="next"'+(st.page<n-1?'':' disabled')+'>Suivant →</button></div>';
}
function bind(root){
  if(bound)return;bound=true;
  root.addEventListener('input',e=>{
    const t=e.target;
    if(t.id==='tx-q'){st.q=t.value;st.page=0;paint(root);return}
    const row=t.closest('.tx-row');if(!row||!t.dataset.l)return;
    const k=row.dataset.k;(st.pend[k]=st.pend[k]||{})[t.dataset.l]=t.value;
    row.classList.toggle('mod',changed(k));
  });
  root.addEventListener('click',async e=>{
    const b=e.target.closest('[data-tx]');if(!b)return;
    const a=b.dataset.tx;
    if(a==='prev'){st.page--;paint(root)}else if(a==='next'){st.page++;paint(root)}
    else if(a==='reset'){const k=b.closest('.tx-row').dataset.k;st.pend[k]={fr:def(k,'fr'),en:def(k,'en'),es:def(k,'es')};paint(root)}
    else if(a==='save')await save(root);
  });
}
async function save(root){
  const o={...cur()};
  for(const k in st.pend){
    const e={};let any=false;
    for(const [l] of LANGS){const v=eff(k,l);if(v!==def(k,l)&&String(v).trim()!==''){e[l]=v;any=true}}
    if(any)o[k]=e;else delete o[k];
  }
  const ok=await Store.save('txt','main',{o});
  if(ok)st.pend={};
  const t=root.querySelector('.sv-toast');if(t){t.hidden=false;t.textContent=ok?'Enregistré. Le site est à jour.':'Échec de l\'enregistrement. Rechargez la page et réessayez.';setTimeout(()=>t.hidden=true,3500)}
  paint(root);
}
window.TX={view,paint};
})();
