/* Gérer ma réservation : changer la date ou les coordonnées, ou annuler (lien du courriel de confirmation).
   Le navigateur n'envoie que les nouvelles valeurs : le serveur applique les délais des conditions et décide (voir admin/src/dgm.php). */
(function(){
const {esc}=K;
const T=x=>window.I18N?I18N.t(x):x;
const API=()=>window.SV_API||'https://admin.saborvoyage.com';
const L=(window.I18N&&I18N.L)||'fr';
const J=r=>r.json().then(j=>({ok:r.ok,status:r.status,j}),()=>({ok:false,status:r.status,j:{}}));
const wa=()=>{const t=String((SV.site||{}).wa||(SV.site||{}).tel1||'').replace(/\D/g,'');return t?'https://wa.me/'+t:'/contact'};
const addDays=(s,n)=>{const d=new Date(s+'T12:00');d.setDate(d.getDate()+n);return d.toISOString().slice(0,10)};
const money=n=>(window.K&&K.payAmt)?K.payAmt(n):n+' MAD';
let ST=null,REF='',KEY='',pick={};
function shell(h,body,cls){document.getElementById('view').innerHTML='<div class="wrap tp mg"><section class="tcard '+(cls||'')+'"><h2>'+h+'</h2>'+body+'</section></div>'}
const wab='<p><a class="btn" href="'+'#'+'" data-wa target="_blank" rel="noopener">WhatsApp</a></p>';
function waBtn(){return '<p><a class="btn ghost" href="'+esc(wa())+'" target="_blank" rel="noopener">'+T('Nous écrire sur WhatsApp')+'</a></p>'}
function fieldHtml(f,open){
  const v=pick[f.f]!==undefined?pick[f.f]:f.value,isSch=f.type==='sch',off=(isSch&&ST.change==='closed')||ST.pending;
  const lab=esc(f.label);
  if(off){return '<div class="k-f"><span>'+lab+'</span><input value="'+esc(show(f.f,f.value))+'" disabled></div>'}
  if(f.f==='date'||f.f==='rdate')return '<div class="k-f"><span>'+lab+'</span>'+Cal.date('data-f="'+f.f+'"',v,{min:addDays(ST.today,1),label:f.label})+'</div>';
  if(f.f==='time'||f.f==='rtime'||f.f==='arr')return '<div class="k-f"><span>'+lab+'</span>'+Cal.time('data-f="'+f.f+'"',v,{label:f.label})+'</div>';
  if(f.f==='a'||f.f==='b')return null;
  const ty=f.f==='email'?'email':f.f==='phone'?'tel':'text';
  return '<label class="k-f"><span>'+lab+'</span><input type="'+ty+'" data-f="'+f.f+'" value="'+esc(v)+'" maxlength="'+(f.f==='email'?160:60)+'" autocomplete="off"></label>';
}
function show(f,v){return /^(date|rdate|a|b)$/.test(f)&&v?Cal.fmt(v):v}
function draw(msg){
  const s=ST,open=s.status==='paid';
  let h='<p class="mg-id"><b>'+esc(s.ref)+'</b>'+(s.code?' · '+esc(s.code):'')+'<br>'+esc(s.label)+'</p>';
  if(msg)h+='<p class="note mg-msg">'+msg+'</p>';
  if(!open){h+='<p>'+T('Cette réservation n\'est plus active.')+'</p>'+hist()+waBtn();shell(T('Gérer ma réservation'),h);return}
  h+='<p class="mg-pol">'+(s.pending?T('Une demande est déjà en cours de traitement. Nous vous répondons par e-mail.'):
     s.change==='auto'?T('Vos changements sont appliqués tout de suite.'):
     s.change==='request'?(s.kind==='transfer'?T('Départ dans moins de 48 h : nous ferons de notre mieux pour accepter votre demande, sans pouvoir le garantir.'):T('Votre demande est envoyée à l\'équipe, qui la confirme par e-mail. Votre réservation reste valable telle quelle d\'ici là.')):
     T('Le changement de date n\'est plus possible depuis le site. Vous pouvez encore corriger vos coordonnées, ou nous écrire sur WhatsApp.'))+'</p>';
  h+='<div class="mg-form"><div class="k-f"><span>'+T('Nom')+'</span><input value="'+esc(s.name)+'" disabled></div><div class="k-f"><span>'+T('Référence')+'</span><input value="'+esc(s.ref)+'" disabled></div>';
  const range=s.fields.some(f=>f.f==='a'),canRange=range&&s.change!=='closed'&&!s.pending;
  s.fields.forEach(f=>{
    if(f.f==='a'){h+=canRange?Cal.btnRange('a',pick.a||f.value,T('Arrivée'))+Cal.btnRange('b',pick.b||s.fields.find(x=>x.f==='b').value,T('Départ')):'<div class="k-f"><span>'+esc(f.label)+'</span><input value="'+esc(show('a',f.value))+'" disabled></div><div class="k-f"><span>'+esc(s.fields.find(x=>x.f==='b').label)+'</span><input value="'+esc(show('b',s.fields.find(x=>x.f==='b').value))+'" disabled></div>';return}
    if(f.f==='b')return;
    const x=fieldHtml(f,open);if(x)h+=x});
  h+='</div>'+(s.pending?'':'<p class="mg-acts"><button class="btn" data-save>'+T('Enregistrer les changements')+'</button></p>')+'<hr class="mg-hr"><div class="mg-cx"><h3>'+T('Annuler la réservation')+'</h3><p class="mg-pol">'+
     (s.cancel==='full'?T('Annulation dans le délai : remboursement intégral sous 14 jours.'):T('Au-delà du délai prévu par les conditions, le montant payé reste acquis à l\'agence.'))+' <a href="/annulation">'+T('Annulation et remboursement')+'</a></p>'
     +'<p><button class="btn ghost" data-cx>'+T('Annuler ma réservation')+'</button></p></div>'+hist()+waBtn();
  shell(T('Gérer ma réservation'),h);
}
function hist(){
  if(!ST.history.length)return '';
  return '<h4>'+T('Historique')+'</h4><ul class="mg-h">'+ST.history.map(m=>'<li><b>'+esc(m.code)+'</b> · '+esc(m.status)+'<small> · '+esc(m.at)+'</small>'+m.changes.map(c=>'<div>'+esc(c.label)+' : '+esc(c.old)+' → <b>'+esc(c.new)+'</b></div>').join('')+'</li>').join('')+'</ul>';
}
function collect(){
  const o={};document.querySelectorAll('.mg-form [data-f]').forEach(e=>{o[e.dataset.f]=e.value});
  Object.assign(o,{a:pick.a,b:pick.b});Object.keys(o).forEach(k=>{if(o[k]===undefined)delete o[k]});
  return o;
}
function post(body){
  return fetch(API()+'/api/mod/'+encodeURIComponent(REF)+'?k='+encodeURIComponent(KEY)+'&l='+L,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body),credentials:'omit'}).then(J).catch(()=>({ok:false,j:{error:T('Le serveur ne répond pas. Réessayez dans un instant.')}}));
}
function load(msg){
  return fetch(API()+'/api/mod/'+encodeURIComponent(REF)+'?k='+encodeURIComponent(KEY)+'&l='+L,{credentials:'omit',cache:'no-store'}).then(J).then(r=>{
    if(!r.ok){shell(T('Réservation introuvable'),'<p>'+T('Ce lien n\'est pas valide. Utilisez le lien de votre e-mail de confirmation, ou demandez-le à nouveau.')+'</p><p><a class="btn" href="/gerer">'+T('Recevoir mon lien')+'</a></p>');return}
    ST=r.j;draw(msg)}).catch(()=>shell(T('Connexion impossible'),'<p>'+T('Impossible de joindre le serveur.')+'</p>'));
}
function onClick(e){
  const t=e.target;
  const rg=t.closest('[data-cal=range]');
  if(rg&&ST){e.preventDefault();const role=rg.dataset.role,a=pick.a||ST.fields.find(x=>x.f==='a').value,b=pick.b||ST.fields.find(x=>x.f==='b').value;
    const busy=d=>ST.blocked.some(k=>k.a<=d&&d<k.b);
    Cal.range({anchor:rg,a,b,min:addDays(ST.today,1),focus:role,blocked:busy,back:()=>document.querySelector('[data-cal=range][data-role='+role+']'),onDone:(x,y)=>{keep();pick.a=x;pick.b=y;draw()}});return}
  if(t.closest('[data-save]')){
    const v=collect();keep();
    const cur={};ST.fields.forEach(f=>cur[f.f]=f.value);const ch={};Object.keys(v).forEach(k=>{if(String(v[k])!==String(cur[k]))ch[k]=v[k]});
    if(!Object.keys(ch).length){draw(T('Aucun changement à enregistrer.'));return}
    t.closest('[data-save]').disabled=true;
    post({action:'change',f:ch}).then(r=>{
      if(!r.ok||r.j.error){pickKeep();draw(esc((r.j&&r.j.error)||''));return}
      pick={};
      load(r.j.tier==='request'?T('Demande envoyée. Nous vous répondons par e-mail.'):T('Changements enregistrés. Un e-mail de confirmation vous est envoyé.'));
    });return}
  if(t.closest('[data-cx]')){
    const full=ST.cancel==='full';
    const box=document.querySelector('.mg-cx');
    box.innerHTML='<h3>'+T('Confirmer l\'annulation ?')+'</h3><p class="mg-pol">'+(full?T('Vous serez remboursé de')+' <b>'+money(ST.refund)+'</b> '+T('sous 14 jours, sur la carte utilisée pour le paiement.'):T('Cette annulation intervient après le délai prévu : le montant payé reste acquis à l\'agence, conformément aux conditions.'))+'</p>'
      +'<p class="mg-acts"><button class="btn" data-cx-yes>'+T('Oui, annuler')+'</button> <button class="btn ghost" data-cx-no>'+T('Non, garder ma réservation')+'</button></p>';return}
  if(t.closest('[data-cx-no]')){draw();return}
  if(t.closest('[data-cx-yes]')){
    t.closest('[data-cx-yes]').disabled=true;
    post({action:'cancel',confirm:true}).then(r=>{
      if(!r.ok||r.j.error){draw(esc((r.j&&r.j.error)||''));return}
      shell(T('Annulation confirmée'),'<p>'+esc(ST.ref)+' · '+esc(ST.label)+'</p><p>'+(r.j.tier==='cancel_full'?T('Le remboursement de')+' <b>'+money(r.j.refund)+'</b> '+T('arrivera sous 14 jours.'):T('Le montant payé reste acquis à l\'agence, conformément aux conditions.'))+'</p><p>'+T('Merci pour votre confiance. Nous restons à votre disposition quand vous en aurez besoin.')+'</p><p><a class="btn" href="/">'+T('Retour à l\'accueil')+'</a></p>');
    });return}
}
function keep(){document.querySelectorAll('.mg-form [data-f]').forEach(e=>{pick[e.dataset.f]=e.value})}
function pickKeep(){keep()}
let bound=false;
function page(ref,k){
  REF=ref;KEY=k;pick={};if(!bound){bound=true;document.addEventListener('click',e=>{if(document.querySelector('.mg'))onClick(e)})}
  shell(T('Un instant'),'<p>'+T('Chargement de votre réservation…')+'</p>');load();
}
/* /gerer : « où est mon lien ? » Le lien part à l'adresse de la réservation, jamais affiché ici. */
function find(){
  shell(T('Gérer ma réservation'),'<p>'+T('Indiquez votre numéro de réservation, votre nom et votre e-mail : nous vous envoyons le lien.')+'</p><form class="mg-find" novalidate>'
   +'<label class="k-f"><span>'+T('Référence')+'</span><input name="ref" placeholder="SV-XXXXXXX" maxlength="11" autocomplete="off" required></label>'
   +'<label class="k-f"><span>'+T('Nom')+'</span><input name="name" maxlength="120" autocomplete="name" required></label>'
   +'<label class="k-f"><span>'+T('E-mail')+'</span><input name="email" type="email" maxlength="160" autocomplete="email" required></label>'
   +'<p class="mg-acts"><button class="btn">'+T('Recevoir mon lien')+'</button></p><p class="note mg-msg" hidden></p></form>');
  document.querySelector('.mg-find').onsubmit=e=>{e.preventDefault();const f=e.target,m=f.querySelector('.mg-msg');
    fetch(API()+'/api/mod/find',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({ref:f.ref.value,name:f.name.value,email:f.email.value,l:L}),credentials:'omit'}).then(J)
     .then(r=>{m.hidden=false;m.textContent=r.j.msg||r.j.error||T('Le serveur ne répond pas. Réessayez dans un instant.')}).catch(()=>{m.hidden=false;m.textContent=T('Le serveur ne répond pas. Réessayez dans un instant.')})};
}
window.Manage={page,find};
})();
