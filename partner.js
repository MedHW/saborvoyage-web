/* Page du partenaire : lit la mission auprès de l'administration avec le jeton de l'adresse (/p/<jeton>) et envoie l'accord.
   Tout ce qui est affiché vient du serveur (textes compris) : rien n'est décidé ici. */
(function(){
'use strict';
var API=/^essai\./i.test(location.hostname)?'https://admin-essai.saborvoyage.com':'https://admin.saborvoyage.com';
var m=location.pathname.match(/\/p\/([A-Za-z0-9_-]{43})\/?$/),tok=m?m[1]:'';
var LS=['fr','ar','en','es'],root=document.getElementById('pp'),nav=document.getElementById('pp-lang');
var lang=(function(){var q=(location.search.match(/[?&]l=([a-z]{2})/)||[])[1],s='';try{s=localStorage.getItem('sv-pl')||''}catch(e){}
  var n=(navigator.language||'fr').slice(0,2).toLowerCase();return [q,s,n,'fr'].filter(function(x){return LS.indexOf(x)>=0})[0]})();
var S=null,err='',busy=false,sure=false,keep={ck:false,em:''};
function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
function call(body){
  return fetch(API+'/api/p/'+tok+(body?'':'?l='+lang),body?{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)}:{cache:'no-store'})
    .then(function(r){return r.json().then(function(j){return {code:r.status,j:j}})});
}
function help(){var c=S.contact||{},t=S.t;
  return '<p class="help"><b>'+esc(t.help)+'</b><span>'+(c.mail?'<a href="mailto:'+esc(c.mail)+'">'+esc(c.mail)+'</a>':'')+(c.wa?' · WhatsApp <a dir="ltr" href="https://wa.me/'+esc(c.wa.replace(/\D/g,''))+'">'+esc(c.wa)+'</a>':'')+'</span></p>'}
function draw(){
  var t=S.t;document.documentElement.lang=S.lang;document.documentElement.dir=S.dir;
  Array.prototype.forEach.call(nav.children,function(b){b.setAttribute('aria-pressed',String(b.dataset.l===S.lang))});
  if(S.status==='off'){document.title='Sabor Voyage';root.className='pp-wrap';
    root.innerHTML='<div class="gone"><span class="pill off">'+esc(t.st_off)+'</span><h1>'+esc(t.off_h)+'</h1><p>'+esc(t.off_p)+'</p>'+help()+'</div>';return}
  document.title=S.title+' · Sabor Voyage';root.className='pp-wrap two';
  var ok=S.status==='ok';
  var steps=S.steps.map(function(s){return '<li><time>'+esc(s.t)+'</time><i></i><div><span class="lbl">'+esc(s.k)+'</span><b>'+esc(s.v)+'</b>'+(s.s?'<small>'+esc(s.s)+'</small>':'')+'</div></li>'}).join('');
  var meta=S.meta.map(function(x){var v=x.tel&&x.v?'<a dir="ltr" href="tel:'+esc(x.v.replace(/[^+\d]/g,''))+'">'+esc(x.v)+'</a>':esc(x.v);
    return '<div'+('tel' in x?' class="w"':'')+'><dt class="lbl">'+esc(x.k)+'</dt><dd>'+v+(x.s?'<small>'+esc(x.s)+'</small>':'')+'</dd></div>'}).join('');
  var acc=ok?'<div class="done"><span class="seal"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span><b>'+esc(t.st_ok)+'</b><p>'+esc(S.accepted)+'</p><p>'+esc(t.done_m)+'</p></div>'
    :'<form class="acc" id="pp-f" novalidate><label class="ck"><input type="checkbox" id="pp-ck"'+(keep.ck?' checked':'')+'><span>'+esc(t.agree)+'</span></label>'
     +'<label class="fld"><span>'+esc(t.email)+'</span><input type="email" id="pp-em" inputmode="email" autocomplete="email" maxlength="190" value="'+esc(keep.em)+'"></label>'
     +(err?'<p class="err" role="alert">'+esc(err)+'</p>':'')
     +'<button class="go"'+(busy?' disabled':'')+'>'+esc(t.accept)+'</button>'
     +'<button type="button" class="no'+(sure?' sure':'')+'" id="pp-no">'+esc(sure?t.decline_ok:t.decline)+'</button></form>';
  root.innerHTML='<div class="pp-main"><div><p class="kick">'+esc(S.kind)+' · '+esc(S.code)+'</p><h1>'+esc(S.title)+'</h1><p class="lede">'+esc(S.desc)+'</p></div>'
    +'<ol class="it">'+steps+'</ol><dl class="meta">'+meta+'</dl>'
    +'<section class="cond"><h2>'+esc(t.cond_h)+'</h2><ol>'+S.cond.map(function(c){return '<li>'+esc(c)+'</li>'}).join('')+'</ol></section></div>'
    +'<aside class="pp-side"><div class="top"><div><span class="lbl">'+esc(t.amount)+'</span><b dir="ltr">'+esc(S.price)+'<i>'+esc(S.cur)+'</i></b></div><span class="pill '+(ok?'ok':'wait')+'">'+esc(ok?t.st_ok:t.st_wait)+'</span></div><hr>'+acc+'<hr>'+help()+'</aside>';
}
function snap(){var c=document.getElementById('pp-ck'),e=document.getElementById('pp-em');if(c)keep={ck:c.checked,em:e.value}}
function load(){
  if(!tok){S={status:'off',lang:'fr',dir:'ltr',t:{st_off:'Proposition retirée',off_h:'Cette proposition n’est plus disponible.',off_p:'',help:'Sabor Voyage'},contact:{}};draw();return}
  call(null).then(function(r){S=r.j;draw()},function(){root.innerHTML='<p class="pp-load">Connexion impossible. Réessayez dans un instant.</p>'});
}
nav.addEventListener('click',function(e){var b=e.target.closest('button');if(!b||b.dataset.l===lang)return;lang=b.dataset.l;try{localStorage.setItem('sv-pl',lang)}catch(x){}snap();err='';sure=false;load()});
root.addEventListener('submit',function(e){e.preventDefault();if(busy||!S||S.status!=='wait')return;snap();
  if(!keep.ck){err=S.t.err_agree;draw();return}
  if(!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(keep.em.trim())){err=S.t.err_email;draw();return}
  busy=true;err='';draw();
  call({do:'accept',agree:true,email:keep.em.trim(),l:lang}).then(function(r){busy=false;if(r.j&&r.j.status){S=r.j}else err=(r.j&&r.j.error)||S.t.err_net;if(r.code===410)return load();draw()},function(){busy=false;err=S.t.err_net;draw()})});
root.addEventListener('click',function(e){if(!e.target.closest('#pp-no')||busy)return;snap();
  if(!sure){sure=true;draw();return}
  busy=true;call({do:'decline',l:lang}).then(function(r){busy=false;sure=false;if(r.j&&r.j.status)S=r.j;draw()},function(){busy=false;err=S.t.err_net;draw()})});
load();
})();
