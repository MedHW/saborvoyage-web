/* Trajet sur mesure : le client voit son trajet et son prix (/t/<jeton>), laisse ses coordonnées et part payer sur Payzone.
   Tout vient du serveur, prix compris : le montant envoyé ne sert qu'à vérifier qu'il n'a pas changé. */
(function(){
'use strict';
var ES=/^essai\./i.test(location.hostname),API=ES?'https://admin-essai.saborvoyage.com':'https://admin.saborvoyage.com';
var m=location.pathname.match(/\/t\/([A-Za-z0-9_-]{22})\/?$/),tok=m?m[1]:'',root=document.getElementById('pp'),nav=document.getElementById('pp-lang');
var lang=((location.search.match(/[?&]l=(fr|en|es|ar)/)||[])[1])||'',S=null,err='',busy=false,t0=Date.now(),v={n:'',e:'',p:'',k:false};
function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
function snap(){var g=function(i){return document.getElementById(i)};if(g('tn'))v={n:g('tn').value,e:g('te').value,p:g('tp').value,k:g('tk').checked}}
function help(){var c=S.contact||{};return '<p class="help"><b>'+esc(S.t.help)+'</b><span>'+(c.mail?'<a href="mailto:'+esc(c.mail)+'">'+esc(c.mail)+'</a>':'')+(c.wa?' · WhatsApp <a dir="ltr" href="https://wa.me/'+esc(c.wa.replace(/\D/g,''))+'">'+esc(c.wa)+'</a>':'')+'</span></p>'}
function draw(){
  var t=S.t;document.documentElement.lang=S.lang;document.documentElement.dir=S.dir;
  Array.prototype.forEach.call(nav.children,function(b){b.setAttribute('aria-pressed',String(b.dataset.l===S.lang))});
  if(S.status!=='open'){var pd=S.status==='paid';root.className='pp-wrap';
    root.innerHTML='<div class="gone"><span class="pill '+(pd?'ok':'off')+'">'+esc(pd?t.st_paid:t.st_off)+'</span><h1>'+esc(pd?t.paid_h:t.off_h)+'</h1><p>'+esc(pd?t.paid_p:t.off_p)+'</p>'+help()+'</div>';return}
  document.title=S.from.n+' → '+S.to.n+' · Sabor Voyage';root.className='pp-wrap two';
  var st=function(h,k,x){return '<li><time>'+esc(h)+'</time><i></i><div><span class="lbl">'+esc(k)+'</span><b>'+esc(x.n)+'</b>'+(x.c?'<small>'+esc(x.c)+'</small>':'')+'</div></li>'};
  var dl=function(k,x,w){return '<div'+(w?' class="w"':'')+'><dt class="lbl">'+esc(k)+'</dt><dd>'+esc(x)+'</dd></div>'};
  var fd=function(i,l,ty,ac,x){return '<label class="fld"><span>'+esc(l)+'</span><input id="'+i+'" type="'+ty+'" autocomplete="'+ac+'" maxlength="120" value="'+esc(x)+'"'+(i==='tn'?' style="direction:inherit"':'')+'></label>'};
  root.innerHTML='<div class="pp-main"><div><p class="kick">'+esc(t.kick)+'</p><h1>'+esc(S.from.n)+' <span aria-hidden="true">'+(S.dir==='rtl'?'←':'→')+'</span> '+esc(S.to.n)+'</h1></div>'
   +'<ol class="it">'+st(S.time,t.from,S.from)+st('',t.to,S.to)+'</ol><dl class="meta">'+dl(t.date,S.date+', '+S.time)+dl(t.pax,S.pax)+(S.veh?dl(t.veh,S.veh,1):'')+'</dl>'+help()+'</div>'
   +'<aside class="pp-side"><div class="top"><div><span class="lbl">'+esc(t.total)+'</span><b dir="ltr">'+esc(S.price)+'<i>MAD</i></b></div></div><p style="font-size:14px;color:var(--mut)">'+esc(t.fixed)+'</p><hr>'
   +'<form class="acc" id="tf" novalidate>'+fd('tn',t.name,'text','name',v.n)+fd('te',t.email,'email','email',v.e)+fd('tp',t.phone,'tel','tel',v.p)
   +'<label class="ck"><input type="checkbox" id="tk"'+(v.k?' checked':'')+'><span>'+esc(t.agree)+' <a href="'+(S.lang==='fr'?'':'/'+S.lang)+'/conditions/transfert" target="_blank" rel="noopener" style="color:inherit">'+esc(t.terms)+'</a></span></label>'
   +(err?'<p class="err" role="alert">'+esc(err)+'</p>':'')+'<button class="go"'+(busy?' disabled':'')+'>'+esc(t.pay)+' <bdi dir="ltr">'+esc(S.price)+' MAD</bdi></button></form><p style="font-size:13.5px;color:var(--mut)">'+esc(t.safe)+'</p></aside>';
}
function load(){fetch(API+'/api/t/'+(tok||'0000000000000000000000')+(lang?'?l='+lang:''),{cache:'no-store',credentials:'omit'}).then(function(r){return r.json()}).then(function(j){if(!j.t)throw 0;S=j;draw()}).catch(function(){root.innerHTML='<p class="pp-load">Connexion impossible. Réessayez dans un instant.</p>'})}
nav.addEventListener('click',function(e){var b=e.target.closest('button');if(!b||(S&&b.dataset.l===S.lang))return;lang=b.dataset.l;snap();err='';load()});
root.addEventListener('submit',function(e){e.preventDefault();if(busy||!S||S.status!=='open')return;snap();var t=S.t,fail=function(x){err=x;busy=false;draw()};
  if(v.n.trim().length<2)return fail(t.e_name);if(!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.e.trim()))return fail(t.e_mail);if(v.p.replace(/\D/g,'').length<6)return fail(t.e_tel);if(!v.k)return fail(t.e_agree);
  busy=true;err='';draw();
  var b={kind:'quote',quote:tok,pay:'full',method:'card',expect:S.expect,expect_due:S.expect,customer:{name:v.n.trim(),email:v.e.trim(),phone:v.p.trim()},accepted:true,lang:S.lang,el:Date.now()-t0,website:''};
  if(ES){try{b.essai_key=localStorage.getItem('sv_essai_key')||''}catch(x){}}
  fetch(API+'/api/booking',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(b),credentials:'omit'}).then(function(r){return r.json().then(function(j){return {c:r.status,j:j}})}).then(function(r){
    if(r.j.pay_url){location.href=r.j.pay_url;return}busy=false;if(r.c===410)return load();fail(S.lang==='fr'&&r.j.error?r.j.error:t.e_net)},function(){fail(t.e_net)})});
load();
})();
