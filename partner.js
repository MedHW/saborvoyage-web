/* Page du partenaire : lit la mission auprès de l'administration avec le jeton de l'adresse (/p/<jeton>) et envoie l'accord.
   Tout ce qui est affiché vient du serveur (textes compris) : rien n'est décidé ici. */
(function(){
'use strict';
var API=/^essai\./i.test(location.hostname)?'https://admin-essai.saborvoyage.com':'https://admin.saborvoyage.com';
var m=location.pathname.match(/\/p\/([A-Za-z0-9_-]{43})\/?$/),tok=m?m[1]:'';
var LS=['fr','ar','en','es'],root=document.getElementById('pp'),nav=document.getElementById('pp-lang');
/* Langue : celle que le partenaire choisit ici (ou ?l= dans l'adresse) ; sinon le serveur ouvre le lien dans la langue fixée par Sabor Voyage pour lui. */
var lang=(function(){var q=(location.search.match(/[?&]l=([a-z]{2})/)||[])[1];return LS.indexOf(q)>=0?q:''})(),navl=(navigator.language||'fr').slice(0,2).toLowerCase();
var S=null,err='',busy=false,sure=false,keep={ck:false,em:''},end=0,clock=0;
function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
function call(body){
  return fetch(API+'/api/p/'+tok+(body?'':(lang?'?l='+lang:'?n='+encodeURIComponent(navl))),body?{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)}:{cache:'no-store'})
    .then(function(r){return r.json().then(function(j){return {code:r.status,j:j}})});
}
function help(){var c=S.contact||{},t=S.t;
  return '<p class="help"><b>'+esc(t.help)+'</b><span>'+(c.mail?'<a href="mailto:'+esc(c.mail)+'">'+esc(c.mail)+'</a>':'')+(c.wa?' · WhatsApp <a dir="ltr" href="https://wa.me/'+esc(c.wa.replace(/\D/g,''))+'">'+esc(c.wa)+'</a>':'')+'</span></p>'}
function draw(){
  var t=S.t;document.documentElement.lang=S.lang;document.documentElement.dir=S.dir;
  Array.prototype.forEach.call(nav.children,function(b){b.setAttribute('aria-pressed',String(b.dataset.l===S.lang))});
  if(S.status==='off'||S.status==='late'){var late=S.status==='late';document.title='Sabor Voyage';root.className='pp-wrap';
    root.innerHTML='<div class="gone"><span class="pill off">'+esc(late?t.st_late:t.st_off)+'</span><h1>'+esc(late?t.late_h:t.off_h)+'</h1><p>'+esc(late?t.late_p:t.off_p)+'</p>'+help()+'</div>';return}
  document.title=S.title+' · Sabor Voyage';root.className='pp-wrap two';
  var ok=S.status==='ok',queue=S.status==='queue';
  var cd=S.left!=null?'<p class="cd'+(queue?' q':'')+'">'+(queue?'':'<span class="lbl">'+esc(t.left)+'</span>')+'<b class="pp-cd" dir="ltr">'+fmt(left())+'</b><small>'+esc(queue?S.note:S.until)+'</small></p>':'';
  var steps=S.steps.map(function(s){return '<li><time>'+esc(s.t)+'</time><i></i><div><span class="lbl">'+esc(s.k)+'</span><b>'+esc(s.v)+'</b>'+(s.s?'<small>'+esc(s.s)+'</small>':'')+'</div></li>'}).join('');
  var meta=S.meta.map(function(x){var v=x.tel&&x.v?'<a dir="ltr" href="tel:'+esc(x.v.replace(/[^+\d]/g,''))+'">'+esc(x.v)+'</a>':esc(x.v);
    return '<div'+('tel' in x?' class="w"':'')+'><dt class="lbl">'+esc(x.k)+'</dt><dd>'+v+(x.s?'<small>'+esc(x.s)+'</small>':'')+'</dd></div>'}).join('');
  var acc=ok?'<div class="done"><span class="seal"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span><b>'+esc(t.st_ok)+'</b><p>'+esc(S.accepted)+'</p><p>'+esc(t.done_m)+'</p></div>'
    :queue?(cd||'<p class="cd q"><small>'+esc(S.note)+'</small></p>')
    :cd+'<form class="acc" id="pp-f" novalidate><label class="ck"><input type="checkbox" id="pp-ck"'+(keep.ck?' checked':'')+'><span>'+esc(t.agree)+'</span></label>'
     +'<label class="fld"><span>'+esc(t.email)+'</span><input type="email" id="pp-em" inputmode="email" autocomplete="email" maxlength="190" value="'+esc(keep.em)+'"></label>'
     +(err?'<p class="err" role="alert">'+esc(err)+'</p>':'')
     +'<button class="go"'+(busy?' disabled':'')+'>'+esc(t.accept)+'</button>'
     +'<button type="button" class="no'+(sure?' sure':'')+'" id="pp-no">'+esc(sure?t.decline_ok:t.decline)+'</button></form>';
  var bar=!ok&&!queue&&S.left!=null?'<p class="pp-bar" role="timer"><span>'+esc(t.left)+'</span><b class="pp-cd" dir="ltr">'+fmt(left())+'</b><small>'+esc(S.until)+'</small></p>':'';
  root.innerHTML=bar+'<div class="pp-main"><div><p class="kick">'+esc(S.kind)+' · '+esc(S.code)+'</p><h1>'+esc(S.title)+'</h1><p class="lede">'+esc(S.desc)+'</p></div>'
    +'<ol class="it">'+steps+'</ol><dl class="meta">'+meta+'</dl>'
    +(S.cond?'<section class="cond"><h2>'+esc(t.cond_h)+'</h2><ol>'+S.cond.map(function(c){return '<li>'+esc(c)+'</li>'}).join('')+'</ol></section>':'')+'</div>'
    +'<aside class="pp-side"><div class="top"><div><span class="lbl">'+esc(t.amount)+'</span><b dir="ltr">'+esc(S.price)+'<i>'+esc(S.cur)+'</i></b></div><span class="pill '+(ok?'ok':queue?'off':'wait')+'">'+esc(ok?t.st_ok:queue?t.st_queue:t.st_wait)+'</span></div><hr>'+acc+'<hr>'+help()+'</aside>';
}
function left(){return Math.max(0,Math.round((end-Date.now())/1000))}
function fmt(s){var h=Math.floor(s/3600),m=Math.floor(s%3600/60),z=function(n){return (n<10?'0':'')+n};return (h?h+':'+z(m):m)+':'+z(s%60)}
/* Compte à rebours : l'heure vient du serveur (secondes restantes). À zéro, ou chaque minute en file d'attente, la page relit son état. */
function arm(){clearInterval(clock);if(!S||S.left==null)return;end=Date.now()+S.left*1000;var n=0;
  clock=setInterval(function(){var s=left(),f=fmt(s);Array.prototype.forEach.call(document.querySelectorAll('.pp-cd'),function(e){e.textContent=f});n++;
    if(s<=0||(S.status==='queue'&&n%45===0)){clearInterval(clock);snap();load()}},1000)}
function snap(){var c=document.getElementById('pp-ck'),e=document.getElementById('pp-em');if(c)keep={ck:c.checked,em:e.value}}
function load(){
  if(!tok){S={status:'off',lang:'fr',dir:'ltr',t:{st_off:'Proposition retirée',off_h:'Cette proposition n’est plus disponible.',off_p:'',help:'Sabor Voyage'},contact:{}};draw();return}
  call(null).then(function(r){S=r.j;arm();draw()},function(){root.innerHTML='<p class="pp-load">Connexion impossible. Réessayez dans un instant.</p>'});
}
nav.addEventListener('click',function(e){var b=e.target.closest('button');if(!b||(S&&b.dataset.l===S.lang))return;lang=b.dataset.l;snap();err='';sure=false;load()});
root.addEventListener('submit',function(e){e.preventDefault();if(busy||!S||S.status!=='wait')return;snap();
  if(!keep.ck){err=S.t.err_agree;draw();return}
  if(!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(keep.em.trim())){err=S.t.err_email;draw();return}
  busy=true;err='';draw();
  call({do:'accept',agree:true,email:keep.em.trim(),l:S.lang}).then(function(r){busy=false;if(r.j&&r.j.status){S=r.j;arm()}else err=(r.j&&r.j.error)||S.t.err_net;if(r.code===410)return load();draw()},function(){busy=false;err=S.t.err_net;draw()})});
root.addEventListener('click',function(e){if(!e.target.closest('#pp-no')||busy)return;snap();
  if(!sure){sure=true;draw();return}
  busy=true;call({do:'decline',l:S.lang}).then(function(r){busy=false;sure=false;if(r.j&&r.j.status){S=r.j;arm()}draw()},function(){busy=false;err=S.t.err_net;draw()})});
load();
})();
