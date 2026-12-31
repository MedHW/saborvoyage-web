/* Onglet «Avis» : les avis Booking.com de chaque appartement.
   Booking bloque les robots côté serveur (mur anti-bot) et son API d'avis est réservée aux partenaires de connexion :
   l'import se fait donc depuis le navigateur de l'équipe. Un marque-page (bk-import.js) lit la page Booking de l'appartement,
   page d'avis après page d'avis, et l'envoie ici en un clic ; les textes ne sont ni modifiés ni traduits.
   Un document «rev» par appartement (id = résidence--appartement) :
   {url, room, synced, score (/10), count, items:[{id, name, country, date:'AAAA-MM', score (/10), title, text, neg, room, src:'bk'|'', show}]}.
   Sur le site, les étoiles sont la note sur 10 divisée par 2. */
(function(){
const esc=s=>String(s??'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const SV=()=>window.SV;
const clone=o=>JSON.parse(JSON.stringify(o));
const R={key:null,work:null,dirty:false,edit:null,form:null,paste:''};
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
  return clone({url:'',room:'',synced:'',score:null,count:null,items:[],...(d||{})});
}
function units(){
  const out=[];
  SV().acc.forEach(a=>a.units.forEach(u=>out.push({a,u,k:key(a,u)})));
  return out;
}
function shown(d){return (d.items||[]).filter(x=>x.show)}
const B=()=>(window.SVBOOT||{}).avis||{};
function ago(iso){
  if(!iso)return '';const t=Date.parse(iso);if(!t)return '';
  const d=Math.floor((Date.now()-t)/864e5);
  return d<1?'aujourd\'hui':d===1?'hier':'il y a '+d+' jours';
}
function bookmarklet(){
  const b=B();if(!b.u||!window.BK_READER)return '';
  return 'javascript:'+encodeURIComponent('('+window.BK_READER.toString()+')('+JSON.stringify({u:b.u,t:b.t})+')');
}

/* ---------- liste des appartements ---------- */
function view(){
  if(R.key)return editor();
  const groups=SV().acc.map(a=>{
    const rows=a.units.map(u=>{
      const k=key(a,u),d=(SV().rev||[]).find(x=>x.id===k)||{items:[]},n=(d.items||[]).length,s=shown(d).length;
      const info=n?'<b>'+s+'</b> avis affiché'+(s>1?'s':'')+' sur '+n+(d.score?' · note Booking '+fmt(d.score)+' / 10':''):'Aucun avis pour le moment';
      return '<li class="sv-item noimg"><div class="sv-it"><b>'+esc(u.n)+'</b><span>'+info+'</span>'+(d.url?'<span class="rv-ok">Lien Booking enregistré'+(d.synced?' · dernier import '+ago(d.synced):' · jamais importé')+'</span>':'<span class="rv-no">Pas encore de lien Booking</span>')+'</div>'+
        '<div class="sv-acts">'+(d.url?'<a class="w" href="'+esc(d.url)+'" target="_blank" rel="noopener noreferrer">Ouvrir sur Booking ↗</a>':'')+'<button class="w" data-rv="open" data-k="'+esc(k)+'">'+(d.url?'Gérer les avis':'Ajouter le lien')+'</button></div></li>';
    }).join('');
    return '<h3 class="rv-res">'+esc(a.name)+'</h3><ul class="sv-list">'+rows+'</ul>';
  }).join('');
  const bm=bookmarklet();
  return '<div class="sv-head"><h2>Avis des voyageurs</h2></div>'+
   '<section class="sv-sec rv-imp"><h3>Importer les avis en un clic</h3>'+
   '<ol class="rv-steps"><li><b>Une fois</b> Glissez ce bouton dans votre barre de favoris : '+(bm?'<a class="sv-btn rv-bm" href="'+esc(bm)+'" data-rv="bm">Importer les avis Booking</a>':'<span class="rv-no">(bouton indisponible : rechargez la page)</span>')+' <small>(barre cachée ? Ctrl + Maj + B)</small></li>'+
   '<li><b>Pour chaque appartement</b> Collez ci-dessous l\'adresse de sa page Booking, puis ouvrez cette page avec le bouton « Ouvrir sur Booking ».</li>'+
   '<li><b>Un clic</b> Sur la page Booking, cliquez sur le favori « Importer les avis Booking ». Il lit tous les avis (quelques secondes) et les envoie ici. Rien à copier à la main.</li></ol>'+
   '<p class="sv-hint">Pourquoi ce bouton ? Booking bloque la lecture par un serveur et réserve son API d\'avis aux logiciels de gestion agréés. Le favori lit la page depuis votre navigateur, comme vous la voyez, sans rien changer aux textes. Relancez-le quand vous voulez : les avis déjà importés ne sont pas dupliqués et gardent leur case cochée. Airbnb : pas encore pris en charge.</p>'+
   '<details class="rv-paste"><summary>Le favori n\'a pas pu envoyer ? Coller les avis</summary><p class="sv-hint">Dans ce cas, le favori a copié les avis : collez-les ici (Ctrl + V).</p><textarea id="rv-paste" rows="3" placeholder="Ctrl + V"></textarea><button type="button" class="sv-btn" data-rv="paste"'+(canEdit()?'':' disabled')+'>Importer ce qui est collé</button></details></section>'+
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
        (x.title?'<p class="rv-t">'+esc(x.title)+'</p>':'')+'<p class="rv-x">'+esc(x.text)+'</p>'+(x.neg?'<p class="rv-x rv-neg"><i>Moins aimé :</i> '+esc(x.neg)+'</p>':'')+(x.src==='bk'?'<p class="rv-src">Importé de Booking.com · texte d\'origine, non modifiable'+(x.room?' · '+esc(x.room):'')+'</p>':'')+'</div>'+
      '<div class="sv-acts rv-acts"><button data-rv="up" aria-label="Monter" '+(i&&ed?'':'disabled')+'>↑</button><button data-rv="down" aria-label="Descendre" '+(i<n-1&&ed?'':'disabled')+'>↓</button>'+
      (x.src==='bk'?'':'<button class="w" data-rv="edit"'+dis+'>Modifier</button>')+'<button class="w x" data-rv="del"'+dis+'>Supprimer</button></div></li>';
  }).join('');
  const fld=(l,id,v,o)=>{o=o||{};return '<label class="sv-f'+(o.cls?' '+o.cls:'')+'"><span>'+l+'</span>'+(o.area?'<textarea id="'+id+'" rows="'+o.area+'" maxlength="1500"'+dis+'>'+esc(v)+'</textarea>':'<input id="'+id+'" '+(o.type?'type="'+o.type+'" ':'')+(o.attr||'')+' value="'+esc(v)+'"'+(o.ph?' placeholder="'+esc(o.ph)+'"':'')+dis+'>')+(o.hint?'<small>'+o.hint+'</small>':'')+'</label>'};
  const prev=sel.slice(0,3).map(x=>'<div class="rv-pc"><div class="rv-top">'+stars(x.score||10)+'<b>'+(x.score?fmt(x.score):'')+'</b></div>'+(x.title?'<p class="rv-t">'+esc(x.title)+'</p>':'')+'<p class="rv-x full">'+esc(x.text)+'</p><span class="rv-who">'+esc([x.name,x.country,when(x.date)].filter(Boolean).join(' · '))+'</span></div>').join('');
  return '<div class="sv-head rv-hd"><button class="sv-btn ghost" data-rv="back">← Tous les avis</button></div>'+
   '<h2 class="rv-h2">'+esc(U.a.name)+' · '+esc(U.u.n)+'</h2>'+
   '<section class="sv-sec"><h3><i class="rv-n">1</i>Lien Booking.com</h3>'+
    '<div class="rv-link">'+fld('Adresse de la page de cet appartement sur Booking','rv-url',d.url,{type:'url',ph:'https://www.booking.com/hotel/ma/…',cls:'grow'})+(d.url?'<a class="sv-btn ghost" href="'+esc(d.url)+'" target="_blank" rel="noopener noreferrer">Ouvrir sur Booking ↗</a>':'')+'</div>'+
    (d.url?'<p class="sv-hint">'+(d.synced?'Dernier import : <b>'+esc(new Date(d.synced).toLocaleString('fr-FR',{dateStyle:'long',timeStyle:'short'}))+'</b> ('+ago(d.synced)+'). ':'Pas encore importé. ')+'Ouvrez la page Booking avec le bouton ci-dessus, puis cliquez sur le favori « Importer les avis Booking ».</p>':'<p class="sv-hint">Collez l\'adresse, enregistrez, puis ouvrez la page pour importer.</p>')+
    fld('Nom de la chambre sur Booking (facultatif)','rv-room',d.room||'',{ph:'Appartement Rachadi',hint:'À remplir seulement si plusieurs appartements du site partagent la même page Booking : seuls les avis dont la chambre contient ce mot arrivent ici.'})+
    '<div class="sv-2 rv-top2">'+fld('Note globale Booking (sur 10)','rv-score',d.score==null?'':fmt(d.score),{attr:'inputmode="decimal"',ph:'9,1',hint:'Facultatif. Affichée en haut des avis.'})+fld('Nombre d\'avis sur Booking','rv-count',d.count??'',{attr:'inputmode="numeric"',ph:'124'})+'</div></section>'+
   '<section class="sv-sec"><h3><i class="rv-n">2</i>'+(R.edit?'Modifier l\'avis':'Ajouter un avis à la main (secours)')+'</h3>'+
    '<p class="sv-hint">Inutile en temps normal : l\'import ramène les avis tout seul. Réservé à un avis que vous voulez ajouter vous-même (il sera affiché tout de suite).</p>'+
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
  R.work.url=g('rv-url').value.trim();R.work.room=(g('rv-room')||{value:''}).value.trim();R.work.score=num(g('rv-score').value);R.work.count=num(g('rv-count').value);
}
function mark(root){R.dirty=true;const m=root.querySelector('.rv-st-msg'),s=root.querySelector('[data-rv=save]');if(m){m.textContent='Modifications non enregistrées';m.classList.add('d')}if(s&&canEdit())s.disabled=false}
let bound=null;
function bind(root){
  if(bound===root)return;bound=root;
  root.addEventListener('input',e=>{
    if(!R.key||!e.target.closest('#rv-root'))return;
    const id=e.target.id;
    if(id==='rv-url'||id==='rv-score'||id==='rv-count'||id==='rv-room'){syncTop();mark(root)}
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
    if(a==='bm'){e.preventDefault();toast(root,'Ne cliquez pas ici : glissez ce bouton dans la barre de favoris du navigateur.');return}
    if(a==='paste'){
      const ta=document.getElementById('rv-paste'),raw=(ta&&ta.value||'').trim();
      if(!raw){toast(root,'Collez d\'abord les avis copiés par le favori (Ctrl + V).');return}
      let p;try{p=JSON.parse(raw);p.t=B().t}catch(x){toast(root,'Ce texte n\'est pas celui du favori. Relancez le favori sur Booking, puis collez.');return}
      try{const r=await fetch(B().u,{method:'POST',headers:{'Content-Type':'text/plain;charset=UTF-8'},body:JSON.stringify(p)});const j=await r.json().catch(()=>({}));
        if(j.ok){toast(root,'Importé. La page se recharge…');setTimeout(()=>location.reload(),900)}
        else toast(root,j.error==='unknown'?'Aucun appartement n\'a ce lien Booking. Collez-le d\'abord sur l\'appartement concerné.':'Import impossible ('+(j.error||r.status)+').')}
      catch(x){toast(root,'Import impossible : '+x.message)}
      return}
    if(a==='open'){R.key=b.dataset.k;R.work=docOf(R.key);R.dirty=false;R.edit=null;R.form=blank();paint(root);scrollTo(0,0);return}
    if(a==='back'){
      if(R.dirty&&!await svAsk('Quitter sans enregistrer les changements ?','Quitter'))return;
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
      else R.work.items.push({id:uid(),show:true,...it});
      R.form=blank();mark(root);paint(root);
      toast(root,'Avis ajouté et coché. Cliquez sur Enregistrer pour le publier.');
      return}
    if(a==='cancel'){R.edit=null;R.form=blank();paint(root);return}
    if(a==='edit'&&I>=0){const x=R.work.items[I];R.edit=x.id;R.form={text:x.text,name:x.name||'',country:x.country||'',score:x.score??'',date:x.date||'',title:x.title||''};paint(root);document.getElementById('rv-form').scrollIntoView({behavior:'smooth',block:'center'});return}
    if(a==='del'&&I>=0){if(!await svAsk('Supprimer cet avis de la liste ?','Supprimer'))return;R.work.items.splice(I,1);if(R.edit)R.edit=null;mark(root);paint(root);return}
    if((a==='up'||a==='down')&&I>=0){const J=a==='up'?I-1:I+1;if(J<0||J>=R.work.items.length)return;const L=R.work.items;[L[I],L[J]]=[L[J],L[I]];mark(root);paint(root);
      const moved=root.querySelector('.rv-row[data-id="'+L[J].id+'"]');if(moved){const bt=moved.querySelector('[data-rv='+a+']:not(:disabled)');(bt||moved).focus&&bt&&bt.focus()}return}
    if(a==='save'){
      const ok=await Store.save('rev',R.key,{url:R.work.url,room:R.work.room||'',synced:R.work.synced||'',score:R.work.score,count:R.work.count,items:R.work.items});
      if(ok){R.dirty=false;
        /* el servidor limpia el documento: se vuelve a leer lo guardado */
        const d=(SV().rev||[]).find(x=>x.id===R.key);if(d)R.work=clone({url:'',score:null,count:null,items:[],...d})}
      const n=ok?shown(R.work).length:0;
      toast(root,!ok?'Échec de l\'enregistrement. Rechargez la page et réessayez.':n?'Enregistré : '+n+' avis affiché'+(n>1?'s':'')+' sur la page du logement (visible d\'ici une minute).':'Enregistré, mais aucun avis n\'est coché : rien ne s\'affiche sur le site. Cochez ceux à montrer, puis Enregistrer.');
      paint(root)}
  });
}
/* app.js appelle view() pour obtenir le HTML et paint(root) ensuite */
window.REV={view:()=>'<div id="rv-root">'+view()+'</div>',paint};
})();
