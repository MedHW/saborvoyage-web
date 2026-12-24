/* Gérer ma réservation : changer la date ou les coordonnées, ou annuler (lien du courriel de confirmation).
   Le navigateur n'envoie que les nouvelles valeurs : le serveur applique les délais des conditions et décide (voir admin/src/dgm.php).
   Rien n'est enregistré sans un récapitulatif confirmé par le client. */
(function(){
const {esc}=K;
const T=x=>(window.I18N?I18N.t(x):x).replace(/ ([?!:])/g,'\u00a0$1');
const API=()=>window.SV_API||'https://admin.saborvoyage.com';
const L=(window.I18N&&I18N.L)||'fr';
const U=p=>(L==='fr'?'':'/'+L)+p;
const J=r=>r.json().then(j=>({ok:r.ok,j}),()=>({ok:false,j:{}}));
const wa=()=>{const t=String((SV.site||{}).wa||(SV.site||{}).tel1||'').replace(/\D/g,'');return t?'https://wa.me/'+t+'?text='+encodeURIComponent(REF||''):U('/contact')};
const addDays=(s,n)=>{const d=new Date(s+'T12:00');d.setDate(d.getDate()+n);return d.toISOString().slice(0,10)};
const money=n=>(window.K&&K.payAmt)?K.payAmt(n):n+' MAD';
const DOWN=()=>T('Le serveur ne répond pas. Réessayez dans un instant.');
const V=()=>document.getElementById('view');
let ST=null,REF='',KEY='',pick={},busy=false;
const field=f=>ST.fields.find(x=>x.f===f);
const shown=(f,v)=>/^(date|rdate|a|b)$/.test(f)&&v?Cal.fmt(v):v;
const val=f=>pick[f]!==undefined?pick[f]:field(f).value;
const waBtn=()=>'<a class="mg-wa" href="'+esc(wa())+'" target="_blank" rel="noopener">'+T('Nous écrire sur WhatsApp')+'</a>';
function plain(h,body){V().innerHTML='<div class="wrap tp mg"><section class="mg-one mg-in"><h1>'+h+'</h1>'+body+'</section></div>'}

/* ---- page ---- */
const DOT={applied:'ok',pending:'wait',rejected:'no',cancel:'no'};
function ro(label,v){return '<div class="mg-ro"><span>'+esc(label)+'</span><b>'+esc(v||'—')+'</b></div>'}
function input(f){
  const v=val(f.f),lab=esc(f.label);
  if(f.tier==='closed')return ro(f.label,shown(f.f,f.value));
  if(f.f==='date'||f.f==='rdate')return '<div class="k-f"><span>'+lab+'</span>'+Cal.date('data-f="'+f.f+'"',v,{min:f.f==='rdate'?val('date'):ST.today,label:f.label})+'</div>';
  if(f.f==='time'||f.f==='rtime')return '<div class="k-f"><span>'+lab+'</span>'+Cal.time('data-f="'+f.f+'"',v,{label:f.label})+'</div>';
  if(f.f==='arr'){let o='';for(let h=15;h<=24;h++)for(const m of h===24?['00']:['00','30']){const t=(h===24?'00':h)+':'+m;o+='<option value="'+t+'"'+(t===v?' selected':'')+'>'+t+'</option>'}
    if(!o.includes('value="'+v+'"'))o='<option value="'+esc(v)+'" selected>'+esc(v)+'</option>'+o;return '<label class="k-f"><span>'+lab+'</span><select data-f="arr">'+o+'</select></label>'}
  if(f.f==='a'||f.f==='b')return Cal.btnRange(f.f,v,f.label);
  const ty=f.f==='email'?'email':f.f==='phone'?'tel':'text';
  return '<label class="k-f'+(ty==='email'?' w':'')+'"><span>'+lab+'</span><input type="'+ty+'" data-f="'+f.f+'" value="'+esc(v)+'" maxlength="'+(f.f==='email'?160:f.f==='flight'?20:60)+'" autocomplete="off"'+(f.f==='flight'?' autocapitalize="characters"':'')+'></label>';
}
function rule(){
  const s=ST;
  if(s.pending)return T('Une demande est déjà en cours de traitement. Nous vous répondons par e-mail.');
  if(s.change==='auto')return T('Vos changements sont appliqués tout de suite.');
  if(s.change==='request')return s.kind==='transfer'?T('Départ dans moins de 48 h : nous ferons de notre mieux pour accepter votre demande, sans pouvoir le garantir.'):T('Votre demande est envoyée à l\'équipe, qui la confirme par e-mail. Votre réservation reste valable telle quelle d\'ici là.');
  return T('Le changement de date n\'est plus possible depuis le site. Vous pouvez encore corriger vos coordonnées, ou nous écrire sur WhatsApp.');
}
function draw(msg,bad,anim){
  const s=ST,sch=s.fields.filter(f=>f.type==='sch'),ops=s.fields.filter(f=>f.type!=='sch');
  let h='<div class="wrap tp mg'+(anim?' go':'')+'"><header class="mg-hd mg-in"><h1>'+T('Gérer ma réservation')+'</h1><p>'+esc(s.label)+'</p></header><div class="mg-g"><div class="mg-main">';
  h+='<p class="mg-msg'+(bad?' bad':'')+'" role="'+(bad?'alert':'status')+'"'+(msg?'':' hidden')+'>'+(msg||'')+'</p>';
  if(!s.open)h+='<section class="mg-s mg-in"><h2>'+T(s.status==='paid'?'Ce service a déjà eu lieu':'Cette réservation n\'est plus active.')+'</h2>'+waBtn()+'</section>';
  else{
    h+='<form class="mg-form" novalidate><section class="mg-s mg-in"><h2>'+T('Date et horaire')+'</h2><p class="mg-pol mg-'+(s.pending?'wait':s.change)+'">'+rule()+'</p><div class="mg-f">'+sch.map(input).join('')+'</div></section>'
     +'<section class="mg-s mg-in"><h2>'+T('Vos coordonnées')+'</h2><div class="mg-f">'+ro(T('Votre nom'),s.name)+ro(T('Numéro de réservation'),s.ref)+ops.map(input).join('')+'</div></section>'
     +'<p class="mg-acts mg-in"><button class="btn" data-save disabled>'+T('Vérifier les changements')+'</button></p></form>';
    h+='<section class="mg-s mg-cx mg-in"><h2>'+T('Annuler la réservation')+'</h2>'+(s.cancel==='none'?'<p class="mg-pol">'+T('Le service a commencé : écrivez-nous sur WhatsApp.')+'</p>':'<p class="mg-pol">'+(s.cancel==='full'?T('Annulation dans le délai : remboursement intégral sous 14 jours.'):T('Au-delà du délai prévu par les conditions, le montant payé reste acquis à l\'agence.'))+' <a href="'+U('/annulation')+'">'+T('Voir les conditions')+'</a></p><button type="button" class="btn ghost" data-cx>'+T('Annuler ma réservation')+'</button>')+'</section>';
  }
  h+='</div><aside class="mg-sum mg-in"><h2>'+T('Votre réservation')+'</h2><dl>'+s.info.map(l=>'<div><dt>'+esc(l[0])+'</dt><dd>'+esc(l[1])+'</dd></div>').join('')+'</dl>'+hist()+(s.open?waBtn():'')+'</aside></div></div>';
  V().innerHTML=h;dirty();
}
function hist(){
  if(!ST.history.length)return '';
  return '<h2>'+T('Historique')+'</h2><ol class="mg-h">'+ST.history.slice().reverse().map(m=>'<li class="'+(DOT[m.state]||'')+'"><b>'+esc(m.status)+'</b><small>'+esc(m.at)+' · '+esc(m.code.replace(/^.*-(M\d+)$/,'$1'))+'</small>'+m.changes.map(c=>'<p>'+esc(c.label)+' : <s>'+esc(c.old)+'</s> '+esc(c.new)+'</p>').join('')+'</li>').join('')+'</ol>';
}
function keep(){document.querySelectorAll('.mg-form [data-f]').forEach(e=>{pick[e.dataset.f]=e.value})}
function changes(){keep();const o={};ST.fields.forEach(f=>{if(pick[f.f]!==undefined&&f.tier!=='closed'&&String(pick[f.f]).trim()!==String(f.value))o[f.f]=pick[f.f]});return o}
function dirty(){const b=document.querySelector('[data-save]');if(b&&ST)b.disabled=!Object.keys(changes()).length}
function say(t){const m=document.querySelector('.mg-msg');if(!m)return;m.hidden=false;m.className='mg-msg bad';m.setAttribute('role','alert');m.innerHTML=t;m.scrollIntoView({block:'center',behavior:'smooth'})}

/* ---- fenêtre de confirmation ---- */
let dlg=null;
function ask(title,body,yes,go,danger){
  if(dlg)dlg.remove();
  dlg=document.createElement('dialog');dlg.className='mg-dlg';dlg.setAttribute('aria-labelledby','mg-dt');
  dlg.innerHTML='<h2 id="mg-dt">'+title+'</h2>'+body+'<p class="mg-err" role="alert" hidden></p><div class="mg-acts"><button type="button" class="btn'+(danger?' danger':'')+'" data-y>'+yes+'</button><button type="button" class="btn ghost" data-n>'+T(danger?'Garder ma réservation':'Revenir')+'</button></div>';
  document.body.appendChild(dlg);const me=dlg,y=me.querySelector('[data-y]');
  me.addEventListener('click',e=>{if(!busy&&(e.target===me||e.target.closest('[data-n]')))me.close()});
  me.addEventListener('cancel',e=>{if(busy)e.preventDefault()});
  y.onclick=()=>{if(busy)return;busy=true;y.disabled=true;y.classList.add('wait');
    go().then(r=>{busy=false;if(!r.ok||r.j.error){y.disabled=false;y.classList.remove('wait');const p=me.querySelector('.mg-err');p.hidden=false;p.textContent=(r.j&&r.j.error)||DOWN();return}me.close();r.done&&r.done()})};
  me.showModal();
}
const url=()=>API()+'/api/mod/'+encodeURIComponent(REF)+'?k='+encodeURIComponent(KEY)+'&l='+L;
const post=b=>fetch(url(),{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(Object.assign({l:L},b)),credentials:'omit'}).then(J).catch(()=>({ok:false,j:{error:DOWN()}}));
function load(msg,anim){
  return fetch(url(),{credentials:'omit',cache:'no-store'}).then(J).then(r=>{
    if(!V()||!document.querySelector('.mg'))return;
    if(!r.ok||!r.j.fields){plain(T('Réservation introuvable'),'<p>'+T('Ce lien n\'est pas valide. Utilisez le lien de votre e-mail de confirmation, ou demandez-le à nouveau.')+'</p><p><a class="btn" href="'+U('/gerer')+'">'+T('Recevoir mon lien')+'</a></p>');return}
    ST=r.j;draw(msg,false,anim);if(msg)scrollTo({top:0,behavior:'smooth'})}).catch(()=>plain(T('Connexion impossible'),'<p>'+DOWN()+'</p><p><button class="btn" data-retry>'+T('Réessayer')+'</button></p>'));
}
function save(b){
  const f=changes();if(!Object.keys(f).length||busy)return;
  busy=true;b.disabled=true;b.classList.add('wait');
  post({action:'change',f}).then(r=>{
    busy=false;b.disabled=false;b.classList.remove('wait');
    if(!r.ok||r.j.error){say(esc((r.j&&r.j.error)||DOWN()));return}
    const p=r.j,rq=p.tier==='request';
    const rows='<dl class="mg-d">'+p.changes.map(c=>'<div><dt>'+esc(c.label)+'</dt><dd><s>'+esc(c.old)+'</s><b>'+esc(c.new)+'</b></dd></div>').join('')
      +(p.delta?'<div><dt>'+T('Nouveau total')+'</dt><dd><span>'+(p.delta>0?'+':'−')+money(Math.abs(p.delta))+'</span><b>'+money(p.total)+'</b></dd></div>':'')+'</dl>';
    ask(T(rq?'Envoyer cette demande ?':'Confirmer ces changements ?'),rows+'<p>'+(rq?(ST.kind==='transfer'?T('Nous ferons de notre mieux pour l\'accepter, sans pouvoir le garantir.'):T('L\'équipe vous répond par e-mail. Votre réservation ne change pas d\'ici là.')):T('Ils prennent effet tout de suite.'))+'</p>',T(rq?'Envoyer la demande':'Confirmer'),
      ()=>post({action:'change',confirm:true,f}).then(r=>Object.assign(r,{done(){pick={};load(r.j.tier==='request'?T('Demande envoyée. Nous vous répondons par e-mail.'):T('Changements enregistrés. Un e-mail de confirmation vous est envoyé.'))}})));
  });
}
function cancel(){
  const full=ST.cancel==='full';
  ask(T('Confirmer l\'annulation ?'),'<p>'+(full?T('Vous serez remboursé de')+' <b>'+money(ST.refund)+'</b> '+T('sous 14 jours, sur la carte utilisée pour le paiement.'):T('Cette annulation intervient après le délai prévu : le montant payé reste acquis à l\'agence, conformément aux conditions.')+' <b>'+money(ST.paid)+'</b>')+'</p>',T('Oui, annuler'),
    ()=>post({action:'cancel',confirm:true}).then(r=>Object.assign(r,{done(){
      plain(T('Annulation confirmée'),'<p class="mg-id">'+esc(ST.ref)+' · '+esc(ST.label)+'</p><p>'+(r.j.tier==='cancel_full'?T('Le remboursement de')+' <b>'+money(r.j.refund)+'</b> '+T('arrivera sous 14 jours.'):T('Le montant payé reste acquis à l\'agence, conformément aux conditions.'))+'</p><p>'+T('Merci pour votre confiance. Nous restons à votre disposition quand vous en aurez besoin.')+'</p><p><a class="btn" href="'+U('/')+'">'+T('Retour à l\'accueil')+'</a></p>');scrollTo(0,0)}})),true);
}
function onClick(e){
  const t=e.target,rg=t.closest('.mg [data-cal=range]');
  if(t.closest('[data-retry]')){load('',true);return}
  if(!ST)return;
  if(rg){e.preventDefault();e.stopPropagation();const role=rg.dataset.role;
    Cal.range({anchor:rg,a:val('a'),b:val('b'),min:ST.today,focus:role,blocked:d=>ST.blocked.some(k=>k.a<=d&&d<k.b),back:()=>document.querySelector('.mg [data-cal=range][data-role='+role+']'),
      onDone:(x,y)=>{keep();pick.a=x;pick.b=y;draw()}});return}
  if(t.closest('.mg [data-cx]'))cancel();
}
let bound=false;
function bind(){if(bound)return;bound=true;
  document.addEventListener('click',e=>{if(document.querySelector('.mg'))onClick(e)});
  document.addEventListener('submit',e=>{if(!e.target.closest('.mg-form'))return;e.preventDefault();save(e.target.querySelector('[data-save]'))});
  for(const ev of ['input','change'])document.addEventListener(ev,e=>{if(ST&&e.target.closest&&e.target.closest('.mg-form'))dirty()});
}
function page(ref,k){
  REF=ref;KEY=k;pick={};ST=null;busy=false;bind();
  V().innerHTML='<div class="wrap tp mg" aria-busy="true"><header class="mg-hd"><h1>'+T('Gérer ma réservation')+'</h1><p>'+T('Chargement de votre réservation…')+'</p></header><div class="mg-g"><div class="mg-main"><div class="mg-sk"></div><div class="mg-sk"></div></div><div class="mg-sk"></div></div></div>';load('',true);
}
/* /gerer : « où est mon lien ? » Le lien part à l'adresse de la réservation, jamais affiché ici. */
function find(){
  ST=null;REF='';bind();
  plain(T('Gérer ma réservation'),'<p>'+T('Indiquez votre numéro de réservation, votre nom et votre e-mail : nous vous envoyons le lien.')+'</p><form class="mg-find" novalidate>'
   +'<label class="k-f"><span>'+T('Numéro de réservation')+'</span><input name="ref" placeholder="SV-XXXXXXX" maxlength="11" autocomplete="off" autocapitalize="characters" required></label>'
   +'<label class="k-f"><span>'+T('Votre nom')+'</span><input name="name" maxlength="120" autocomplete="name" required></label>'
   +'<label class="k-f"><span>'+T('Votre e-mail')+'</span><input name="email" type="email" maxlength="160" autocomplete="email" required></label>'
   +'<p class="mg-msg" role="status" hidden></p><p class="mg-acts"><button class="btn">'+T('Recevoir mon lien')+'</button></p></form>');
  document.querySelector('.mg-find').onsubmit=e=>{e.preventDefault();const f=e.target,m=f.querySelector('.mg-msg'),b=f.querySelector('button'),el=f.elements;
    const show=(t,bad)=>{m.hidden=false;m.className='mg-msg'+(bad?' bad':'');m.textContent=t};
    if(!/^SV-[A-Z0-9]{7}$/i.test(el.ref.value.trim())||!el.name.value.trim()||!/^\S+@\S+\.\S+$/.test(el.email.value.trim())){show(T('Vérifiez le numéro, le nom et l\'e-mail.'),true);return}
    b.disabled=true;b.classList.add('wait');
    fetch(API()+'/api/mod/find',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({ref:el.ref.value.trim(),name:el.name.value,email:el.email.value,l:L}),credentials:'omit'}).then(J)
     .then(r=>show(r.j.msg||r.j.error||DOWN(),!r.j.msg)).catch(()=>show(DOWN(),true)).then(()=>{b.disabled=false;b.classList.remove('wait')})};
}
window.Manage={page,find};
})();
