/* Onglet «Avis» : les avis Booking.com de chaque appartement.
   Booking n'autorise pas la lecture automatique de ses pages (conditions d'utilisation, et ses pages bloquent les robots) :
   l'admin garde donc le lien de l'annonce, l'équipe copie les avis qu'elle veut montrer, puis coche ceux qui s'affichent
   et choisit leur ordre. Un document «rev» par appartement (id = résidence--appartement) :
   {url, score (/10), count, items:[{id, name, country, date:'AAAA-MM', score (/10), title, text, show}]}.
   Sur le site, les étoiles sont la note sur 10 divisée par 2. */
(function(){
const esc=s=>String(s??'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const SV=()=>window.SV;
const clone=o=>JSON.parse(JSON.stringify(o));
const R={key:null,work:null,dirty:false,edit:null,form:null};
const key=(a,u)=>a.id+'--'+u.id;
const fmt=n=>(Math.round(n*10)/10).toFixed(1).replace('.',',');
const uid=()=>Math.random().toString(36).slice(2,10);
const canEdit=()=>!window.Store||Store.canEdit;
function stars(s){
  const v=Math.max(0,Math.min(5,Math.round(s/2*2)/2)),p=Math.round(v/5*100);
  return '<span class="rv-st" style="--p:'+p+'%" role="img" aria-label="'+fmt(v)+' sur 5">★★★★★</span>';
}
function when(d){
  if(!d)return '';const m=/^(\d{4})-(\d{2})/.exec(d);if(!m)return '';
  return new Date(+m[1],+m[2]-1,1).toLocaleDateString('fr-FR',{month:'long',year:'numeric'});
}
function docOf(k){
  const d=(SV().rev||[]).find(x=>x.id===k);
  return clone({url:'',score:null,count:null,items:[],...(d||{})});
}
function units(){
  const out=[];
  SV().acc.forEach(a=>a.units.forEach(u=>out.push({a,u,k:key(a,u)})));
  return out;
}
function shown(d){return (d.items||[]).filter(x=>x.show)}

/* ---------- liste des appartements ---------- */
function view(){
  if(R.key)return editor();
  const groups=SV().acc.map(a=>{
    const rows=a.units.map(u=>{
      const k=key(a,u),d=(SV().rev||[]).find(x=>x.id===k)||{items:[]},n=(d.items||[]).length,s=shown(d).length;
      const info=n?'<b>'+s+'</b> avis affiché'+(s>1?'s':'')+' sur '+n+(d.score?' · note Booking '+fmt(d.score)+' / 10':''):'Aucun avis pour le moment';
      return '<li class="sv-item noimg"><div class="sv-it"><b>'+esc(u.n)+'</b><span>'+info+'</span>'+(d.url?'<span class="rv-ok">Lien Booking enregistré</span>':'<span class="rv-no">Pas encore de lien Booking</span>')+'</div>'+
        '<div class="sv-acts"><button class="w" data-rv="open" data-k="'+esc(k)+'">'+(n?'Gérer les avis':'Ajouter des avis')+'</button></div></li>';
    }).join('');
    return '<h3 class="rv-res">'+esc(a.name)+'</h3><ul class="sv-list">'+rows+'</ul>';
  }).join('');
  return '<div class="sv-head"><h2>Avis des voyageurs</h2></div>'+
   '<ol class="rv-steps"><li><b>Le lien</b> Collez l\'adresse Booking.com de l\'appartement.</li><li><b>Les avis</b> Copiez ceux que vous voulez montrer.</li><li><b>Le choix</b> Cochez ceux qui s\'affichent et réglez leur ordre.</li></ol>'+
   '<p class="sv-hint">Booking ne laisse pas un site lire automatiquement ses avis : c\'est pourquoi vous les copiez vous-même. Ça vous laisse aussi choisir lesquels vous montrez. Sur le site, ils apparaissent sur la page du logement, avec les étoiles.</p>'+
   (groups||'<p class="sv-empty">Ajoutez d\'abord un logement dans l\'onglet Logements.</p>');
}

/* ---------- un appartement ---------- */
function editor(){
  const U=units().find(x=>x.k===R.key);
  if(!U){R.key=null;return view()}
  const d=R.work,ed=canEdit(),dis=ed?'':' disabled',f=R.form;
  const n=d.items.length,sel=shown(d);let rank=0;
  const rows=d.items.map((x,i)=>{
    const r=x.show?++rank:0;
    return '<li class="rv-row'+(x.show?' on':'')+'" data-id="'+esc(x.id)+'">'+
      '<label class="rv-tick"><input type="checkbox" data-rv-show'+(x.show?' checked':'')+dis+'><span class="rv-box" aria-hidden="true">'+(r||'')+'</span><span class="rv-lab">'+(x.show?'Affiché':'Masqué')+'</span></label>'+
      '<div class="rv-main"><div class="rv-top">'+(x.score?stars(x.score)+'<b>'+fmt(x.score)+'</b>':'<span class="rv-none">Sans note</span>')+
        '<span class="rv-who">'+esc([x.name,x.country,when(x.date)].filter(Boolean).join(' · '))+'</span></div>'+
        (x.title?'<p class="rv-t">'+esc(x.title)+'</p>':'')+'<p class="rv-x">'+esc(x.text)+'</p></div>'+
      '<div class="sv-acts rv-acts"><button data-rv="up" aria-label="Monter" '+(i&&ed?'':'disabled')+'>↑</button><button data-rv="down" aria-label="Descendre" '+(i<n-1&&ed?'':'disabled')+'>↓</button>'+
      '<button class="w" data-rv="edit"'+dis+'>Modifier</button><button class="w x" data-rv="del"'+dis+'>Supprimer</button></div></li>';
  }).join('');
  const fld=(l,id,v,o)=>{o=o||{};return '<label class="sv-f'+(o.cls?' '+o.cls:'')+'"><span>'+l+'</span>'+(o.area?'<textarea id="'+id+'" rows="'+o.area+'" maxlength="1500"'+dis+'>'+esc(v)+'</textarea>':'<input id="'+id+'" '+(o.type?'type="'+o.type+'" ':'')+(o.attr||'')+' value="'+esc(v)+'"'+(o.ph?' placeholder="'+esc(o.ph)+'"':'')+dis+'>')+(o.hint?'<small>'+o.hint+'</small>':'')+'</label>'};
  const prev=sel.slice(0,3).map(x=>'<div class="rv-pc"><div class="rv-top">'+stars(x.score||10)+'<b>'+(x.score?fmt(x.score):'')+'</b></div>'+(x.title?'<p class="rv-t">'+esc(x.title)+'</p>':'')+'<p class="rv-x full">'+esc(x.text)+'</p><span class="rv-who">'+esc([x.name,x.country,when(x.date)].filter(Boolean).join(' · '))+'</span></div>').join('');
  return '<div class="sv-head rv-hd"><button class="sv-btn ghost" data-rv="back">← Tous les avis</button></div>'+
   '<h2 class="rv-h2">'+esc(U.a.name)+' · '+esc(U.u.n)+'</h2>'+
   '<section class="sv-sec"><h3><i class="rv-n">1</i>Lien Booking.com</h3>'+
    '<div class="rv-link">'+fld('Adresse de la page de cet appartement sur Booking','rv-url',d.url,{type:'url',ph:'https://www.booking.com/hotel/ma/…',cls:'grow'})+(d.url?'<a class="sv-btn ghost" href="'+esc(d.url)+'" target="_blank" rel="noopener noreferrer">Ouvrir sur Booking ↗</a>':'')+'</div>'+
    '<div class="sv-2 rv-top2">'+fld('Note globale Booking (sur 10)','rv-score',d.score==null?'':fmt(d.score),{attr:'inputmode="decimal"',ph:'9,1',hint:'Facultatif. Affichée en haut des avis.'})+fld('Nombre d\'avis sur Booking','rv-count',d.count??'',{attr:'inputmode="numeric"',ph:'124'})+'</div></section>'+
   '<section class="sv-sec"><h3><i class="rv-n">2</i>'+(R.edit?'Modifier l\'avis':'Ajouter un avis')+'</h3>'+
    '<p class="sv-hint">Ouvrez la page Booking, copiez un avis, collez-le ici. Le texte reste dans sa langue d\'origine.</p>'+
    '<div id="rv-form">'+fld('Texte de l\'avis','rv-text',f.text,{area:4})+
    '<div class="sv-2">'+fld('Prénom du voyageur','rv-name',f.name,{ph:'Sophie'})+fld('Pays','rv-country',f.country,{ph:'France'})+'</div>'+
    '<div class="sv-2">'+fld('Note de l\'avis (sur 10)','rv-sc',f.score,{attr:'inputmode="decimal"',ph:'9'})+fld('Mois du séjour','rv-date',f.date,{type:'month'})+'</div>'+
    fld('Titre (facultatif)','rv-title',f.title,{ph:'Un séjour parfait'})+
    '<div class="rv-fb">'+(R.edit?'<button type="button" class="sv-btn ghost" data-rv="cancel">Annuler</button>':'')+'<button type="button" class="sv-btn" data-rv="add"'+dis+'>'+(R.edit?'Mettre à jour l\'avis':'+ Ajouter à la liste')+'</button></div></div></section>'+
   '<section class="sv-sec"><h3><i class="rv-n">3</i>Ce qui s\'affiche sur le site</h3>'+
    (n?'<p class="sv-hint">Cochez les avis à montrer. Ils s\'affichent dans l\'ordre de cette liste (le numéro vous le rappelle). Les flèches changent l\'ordre. <b>'+sel.length+'</b> sur '+n+' affiché'+(sel.length>1?'s':'')+'.</p><ul class="rv-list">'+rows+'</ul>':'<p class="sv-empty">Aucun avis pour le moment. Ajoutez le premier ci-dessus.</p>')+'</section>'+
   (sel.length?'<section class="sv-sec"><h3>Aperçu</h3><p class="sv-hint">Voici comment les premiers avis apparaissent sur la page du logement.</p>'+
     '<div class="rv-sum">'+(d.score?'<span class="rv-big">'+fmt(d.score)+'</span>'+stars(d.score)+'<span>'+(d.count?d.count+' avis · ':'')+'Booking.com</span>':'<span>Avis Booking.com</span>')+'</div><div class="rv-pv">'+prev+'</div></section>':'')+
   '<div class="sv-save rv-save"><span class="rv-st-msg'+(R.dirty?' d':'')+'">'+(R.dirty?'Modifications non enregistrées':'Tout est enregistré')+'</span><button class="sv-btn" data-rv="save"'+(R.dirty&&ed?'':' disabled')+'>Enregistrer</button></div>';
}

function toast(root,t){const e=root.querySelector('.sv-toast');if(!e)return;e.textContent=t;e.hidden=false;clearTimeout(toast.t);toast.t=setTimeout(()=>e.hidden=true,3500)}
const blank=()=>({text:'',name:'',country:'',score:'',date:'',title:''});
function paint(root){
  const b=root.querySelector('.sv-body');if(!b)return;
  const keep=b.querySelector('.sv-toast');
  const body=b.querySelector('#rv-root');if(body)body.innerHTML=view();
  bind(root);
}
const num=v=>{const n=parseFloat(String(v).replace(',','.'));return isFinite(n)?n:null};
function readForm(){
  const g=id=>(document.getElementById(id)||{}).value||'';
  return {text:g('rv-text').trim(),name:g('rv-name').trim(),country:g('rv-country').trim(),score:g('rv-sc'),date:g('rv-date'),title:g('rv-title').trim()};
}
function syncTop(){
  const g=id=>document.getElementById(id);if(!g('rv-url'))return;
  R.work.url=g('rv-url').value.trim();R.work.score=num(g('rv-score').value);R.work.count=num(g('rv-count').value);
}
function mark(root){R.dirty=true;const m=root.querySelector('.rv-st-msg'),s=root.querySelector('[data-rv=save]');if(m){m.textContent='Modifications non enregistrées';m.classList.add('d')}if(s&&canEdit())s.disabled=false}
let bound=null;
function bind(root){
  if(bound===root)return;bound=root;
  root.addEventListener('input',e=>{
    if(!R.key||!e.target.closest('#rv-root'))return;
    const id=e.target.id;
    if(id==='rv-url'||id==='rv-score'||id==='rv-count'){syncTop();mark(root)}
    else if(id&&id.startsWith('rv-'))R.form=readForm();
  });
  root.addEventListener('change',e=>{
    const c=e.target.closest('[data-rv-show]');if(!c||!R.key)return;
    const id=c.closest('.rv-row').dataset.id,x=R.work.items.find(y=>y.id===id);if(!x)return;
    syncTop();x.show=c.checked;mark(root);paint(root);
  });
  root.addEventListener('click',async e=>{
    const b=e.target.closest('[data-rv]');if(!b||!root.contains(b))return;
    const a=b.dataset.rv;
    if(a==='open'){R.key=b.dataset.k;R.work=docOf(R.key);R.dirty=false;R.edit=null;R.form=blank();paint(root);scrollTo(0,0);return}
    if(a==='back'){
      if(R.dirty&&!confirm('Quitter sans enregistrer les changements ?'))return;
      R.key=null;R.work=null;R.dirty=false;paint(root);scrollTo(0,0);return}
    if(!R.key)return;
    syncTop();
    const row=b.closest('.rv-row'),I=row?R.work.items.findIndex(x=>x.id===row.dataset.id):-1;
    if(a==='add'){
      const f=readForm();
      if(!f.text){toast(root,'Écrivez le texte de l\'avis.');document.getElementById('rv-text').focus();return}
      const sc=num(f.score);if(f.score&&(sc===null||sc<1||sc>10)){toast(root,'La note doit être entre 1 et 10.');document.getElementById('rv-sc').focus();return}
      const it={name:f.name,country:f.country,date:f.date,score:sc,title:f.title,text:f.text};
      if(R.edit){const x=R.work.items.find(y=>y.id===R.edit);if(x)Object.assign(x,it);R.edit=null}
      else R.work.items.push({id:uid(),show:false,...it});
      R.form=blank();mark(root);paint(root);
      toast(root,'Avis ajouté à la liste. Cochez-le pour l\'afficher.');
      return}
    if(a==='cancel'){R.edit=null;R.form=blank();paint(root);return}
    if(a==='edit'&&I>=0){const x=R.work.items[I];R.edit=x.id;R.form={text:x.text,name:x.name||'',country:x.country||'',score:x.score??'',date:x.date||'',title:x.title||''};paint(root);document.getElementById('rv-form').scrollIntoView({behavior:'smooth',block:'center'});return}
    if(a==='del'&&I>=0){if(!confirm('Supprimer cet avis de la liste ?'))return;R.work.items.splice(I,1);if(R.edit)R.edit=null;mark(root);paint(root);return}
    if((a==='up'||a==='down')&&I>=0){const J=a==='up'?I-1:I+1;if(J<0||J>=R.work.items.length)return;const L=R.work.items;[L[I],L[J]]=[L[J],L[I]];mark(root);paint(root);
      const moved=root.querySelector('.rv-row[data-id="'+L[J].id+'"]');if(moved){const bt=moved.querySelector('[data-rv='+a+']:not(:disabled)');(bt||moved).focus&&bt&&bt.focus()}return}
    if(a==='save'){
      const ok=await Store.save('rev',R.key,{url:R.work.url,score:R.work.score,count:R.work.count,items:R.work.items});
      if(ok){R.dirty=false;
        /* el servidor limpia el documento: se vuelve a leer lo guardado */
        const d=(SV().rev||[]).find(x=>x.id===R.key);if(d)R.work=clone({url:'',score:null,count:null,items:[],...d})}
      toast(root,ok?'Enregistré. Les avis cochés sont sur le site.':'Échec de l\'enregistrement. Rechargez la page et réessayez.');
      paint(root)}
  });
}
/* app.js appelle view() pour obtenir le HTML et paint(root) ensuite */
window.REV={view:()=>'<div id="rv-root">'+view()+'</div>',paint};
})();
