/* Sous-traitance (page /reservations/<ref>/sous-traiter).
   1) Formulaire : le reste pour l'agence se calcule pendant la saisie du montant.
   2) Liste de partenaires : lignes ajoutées à la suite ; à partir de deux, le délai de réponse apparaît.
   3) Liens prêts : pour chaque partenaire, son image (1080 × 1350, avec son QR) est dessinée ici ; WhatsApp, copie du lien, téléchargement ; compte à rebours du tour en cours. */
(function(){
'use strict';
var pr=document.getElementById('ptn-price'),rest=document.getElementById('ptn-rest');
if(pr&&rest){
  var total=+pr.dataset.total||0,nf=function(n){return String(n).replace(/\B(?=(\d{3})+(?!\d))/g,' ')};
  pr.addEventListener('input',function(){
    var v=+pr.value.replace(/\D/g,'').slice(0,6)||0;pr.value=v?String(v):'';
    rest.textContent='Total de la réservation : '+nf(total)+' MAD.'+(v?' Il reste '+nf(total-v)+' MAD pour l’agence.':'');
    rest.classList.toggle('neg',v>total);
  });
  pr.focus();
}
var D=window.PTN||{},rows=document.getElementById('ptn-rows');
if(rows){
  var add=document.getElementById('ptn-add'),mins=document.getElementById('ptn-mins'),sub=document.getElementById('ptn-sub'),max=+rows.dataset.max||8,known=D.known||[];
  var sync=function(){var n=rows.children.length;
    Array.prototype.forEach.call(rows.children,function(r,i){r.querySelector('i').textContent=n>1?i+1:'';r.querySelector('.ptn-x').hidden=n<2});
    rows.classList.toggle('many',n>1);var nl=document.getElementById('ptn-nolim'),sl=mins.querySelector('select');nl.disabled=nl.hidden=n>1;if(n>1&&sl.value==='0')sl.value='60';
    document.getElementById('ptn-mins-h').textContent=n>1?'Sans réponse dans ce délai, son lien s’éteint et le service passe au suivant.':'Sans réponse dans ce délai, son lien s’éteint.';add.hidden=n>=max;sub.textContent=n>1?'Créer les '+n+' liens':'Créer le lien'};
  add.addEventListener('click',function(){var r=rows.children[0].cloneNode(true);Array.prototype.forEach.call(r.querySelectorAll('input'),function(i){i.value=''});r.querySelector('select').value=rows.children[rows.children.length-1].querySelector('select').value;rows.appendChild(r);sync();r.querySelector('input').focus()});
  rows.addEventListener('click',function(e){var b=e.target.closest('.ptn-x');if(b&&rows.children.length>1){b.parentNode.remove();sync()}});
  rows.addEventListener('input',function(e){var i=e.target;if(i.name!=='partner[]')return;var c=i.parentNode.querySelector('[name="contact[]"]'),v=i.value.trim().toLowerCase();
    known.forEach(function(k){if(k.n.toLowerCase()===v){if(!c.value)c.value=k.c;if(k.l)i.parentNode.querySelector('select').value=k.l}})});
  sync();
}
/* « Ajouter un autre partenaire » : un partenaire déjà connu retrouve son contact et sa langue. */
var af=document.querySelector('.ptn-addp form');
if(af&&D.known)af.elements.partner.addEventListener('input',function(){var v=this.value.trim().toLowerCase();D.known.forEach(function(k){if(k.n.toLowerCase()===v){if(!af.elements.contact.value)af.elements.contact.value=k.c;if(k.l)af.elements.lang.value=k.l}})});
var cards=D.cards||[];
if(!cards.length)return;
var W=1080,H=1350,x,P,INK='#1A1512',PAPER='#F5F1EA',MUT='#6F655C',LINE='#E2D9CC',GOLD='#DDCB72';
var SER='Georgia,"Times New Roman",serif',SAN='system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif';
function wrap(t,font,max,lines){x.font=font;var w=String(t).split(/\s+/),o=[],l='';
  for(var i=0;i<w.length;i++){var k=l?l+' '+w[i]:w[i];if(x.measureText(k).width>max&&l){o.push(l);l=w[i]}else l=k}
  if(l)o.push(l);if(o.length>lines){o=o.slice(0,lines);o[lines-1]=o[lines-1].replace(/.{2}$/,'…')}return o}
function spaced(t,px,y,font,color,gap){x.font=font;x.fillStyle=color;var c=px;for(var i=0;i<t.length;i++){x.fillText(t[i],c,y);c+=x.measureText(t[i]).width+gap}return c}
/* tx : texte aligné au bord de lecture (gauche, ou droite en arabe) ; xl = distance à ce bord. */
function tx(t,xl,y){x.textAlign=P.rtl?'right':'left';x.fillText(t,P.rtl?W-xl:xl,y);x.textAlign='left'}
function label(t,xl,y,font,color,gap){if(P.rtl){x.font=font.replace('600 26px','600 30px');x.fillStyle=color;tx(t,xl,y)}else spaced(t,xl,y,font,color,gap)}
function draw(logo){
  x.direction=P.rtl?'rtl':'ltr';
  x.fillStyle=PAPER;x.fillRect(0,0,W,H);
  x.fillStyle=INK;x.fillRect(0,0,W,190);
  x.textBaseline='alphabetic';
  if(logo){var lh=96,lw=logo.width*lh/logo.height;x.drawImage(logo,64,47,lw,lh)}
  else{x.fillStyle=GOLD;x.font='600 44px '+SAN;x.textAlign='left';x.direction='ltr';x.fillText('Sabor Voyage',64,112);x.direction=P.rtl?'rtl':'ltr'}
  var lab=P.lab||'PROPOSITION DE MISSION',f='600 26px '+SAN,ly=P.who?92:106;x.fillStyle=GOLD;
  if(P.rtl){x.font='600 30px '+SAN;x.textAlign='right';x.fillText(lab,W-64,ly);x.textAlign='left'}
  else{x.font=f;var lw2=0;for(var i=0;i<lab.length;i++)lw2+=x.measureText(lab[i]).width+5;spaced(lab,W-64-lw2,ly,f,GOLD,5)}
  if(P.who){x.font='400 28px '+SAN;x.fillStyle='#fff';var ww=wrap(P.who,x.font,520,1)[0]||'';x.textAlign='right';x.fillText(ww,W-64,134);x.textAlign='left'}
  var y=330;x.fillStyle=INK;
  wrap(P.title,'400 86px '+SER,W-128,3).forEach(function(l){x.font='400 86px '+SER;tx(l,64,y);y+=96});
  y+=30;
  [[P.when,P.where],[P.pax,P.kind]].forEach(function(r){
    x.fillStyle=INK;x.font='600 38px '+SAN;tx(wrap(r[0],x.font,W-128,1)[0]||'',64,y);y+=50;
    x.fillStyle=MUT;x.font='400 34px '+SAN;tx(wrap(r[1],x.font,W-128,1)[0]||'',64,y);y+=74;
  });
  var fy=H-330;x.fillStyle=LINE;x.fillRect(0,fy,W,2);
  label(P.amt||'MONTANT VERSÉ',64,fy+92,'600 26px '+SAN,MUT,4);
  x.direction='ltr';x.fillStyle=INK;x.font='400 132px '+SER;var pw=x.measureText(P.price).width;x.font='600 34px '+SAN;var mw=x.measureText('MAD').width,px=P.rtl?W-64-pw-16-mw:64;
  x.font='400 132px '+SER;x.fillText(P.price,px,fy+222);x.font='600 34px '+SAN;x.fillText('MAD',px+pw+16,fy+222);
  x.direction=P.rtl?'rtl':'ltr';
  x.fillStyle=MUT;x.font='400 30px '+SAN;tx(wrap(P.note||'Scannez pour voir et accepter','400 30px '+SAN,W-64-250-64-30,1)[0]||'',64,fy+280);
  var M=P.qr,n=M.length,box=250,pad=16,cell=Math.floor((box-2*pad)/n),q=cell*n,bx=P.rtl?64:W-64-box,by=fy+44;
  x.fillStyle='#fff';x.fillRect(bx,by,box,box);x.fillStyle=INK;var ox=bx+(box-q)/2,oy=by+(box-q)/2;
  for(var r=0;r<n;r++)for(var c=0;c<n;c++)if(M[r][c])x.fillRect(ox+c*cell,oy+r*cell,cell,cell);
}
var logo=null;
function paint(el){P=cards[+el.dataset.i];var cv=el.querySelector('canvas');x=cv.getContext('2d');draw(logo)}
var els=document.querySelectorAll('.ptn-card[data-i]');
Array.prototype.forEach.call(els,paint);
var im=new Image();im.onload=function(){logo=im;Array.prototype.forEach.call(els,paint)};im.src='/assets/logo-v2.png';
function blob(cv,cb){try{cv.toBlob(cb,'image/png')}catch(e){cb(null)}}
function flash(b,t){var o=b.textContent;b.textContent=t;setTimeout(function(){b.textContent=o},1800)}
document.addEventListener('click',function(e){
  var b=e.target.closest('[data-a]'),el=b&&b.closest('.ptn-card[data-i]');if(!el)return;
  var C=cards[+el.dataset.i],cv=el.querySelector('canvas'),a=b.dataset.a;
  if(a==='cp'){(navigator.clipboard?navigator.clipboard.writeText(C.url):Promise.reject()).then(function(){flash(b,'Lien copié')},function(){
    var i=document.createElement('input');i.value=C.url;document.body.appendChild(i);i.select();var ok=false;try{ok=document.execCommand('copy')}catch(x){}i.remove();flash(b,ok?'Lien copié':'Copie impossible')})}
  else if(a==='dl'){e.preventDefault();
    blob(cv,function(bl){if(!bl)return;var l=document.createElement('a');l.href=URL.createObjectURL(bl);l.download=C.file;document.body.appendChild(l);l.click();l.remove();setTimeout(function(){URL.revokeObjectURL(l.href)},4000)})}
  else if(a==='wa'){
    var wa=function(){window.open('https://wa.me/'+(C.wa||'')+'?text='+encodeURIComponent(C.msg),'_blank','noopener')};
    blob(cv,function(bl){
      var f=bl&&window.File?new File([bl],C.file,{type:'image/png'}):null;
      if(f&&navigator.canShare&&navigator.canShare({files:[f]}))navigator.share({files:[f],text:C.msg}).catch(function(x){if(!x||x.name!=='AbortError')wa()});
      else wa();
    })}
});
/* Compte à rebours du tour en cours ; à zéro, la page se recharge et montre le suivant. */
Array.prototype.forEach.call(document.querySelectorAll('.tg[data-left]'),function(cd){var end=Date.now()+(+cd.dataset.left)*1000,lab=cd.textContent,tick=function(){var s=Math.round((end-Date.now())/1000);
  if(s<=0){location.reload();return}
  var h=Math.floor(s/3600),m=Math.floor(s%3600/60),z=function(n){return (n<10?'0':'')+n};
  cd.textContent=lab+' · '+(h?h+' h '+z(m):m+':'+z(s%60));setTimeout(tick,1000)};tick()});
})();
