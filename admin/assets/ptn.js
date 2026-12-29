/* Sous-traitance (page /reservations/<ref>/sous-traiter).
   1) Formulaire : le reste pour l'agence se calcule pendant la saisie du montant.
   2) Lien prêt : l'image de la proposition (1080 × 1350, avec QR) est dessinée ici ; WhatsApp, copie du lien, téléchargement. */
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
var P=window.PTN,cv=document.getElementById('ptn-cv');
if(!P||!cv)return;
var W=1080,H=1350,x=cv.getContext('2d'),INK='#1A1512',PAPER='#F5F1EA',MUT='#6F655C',LINE='#E2D9CC',GOLD='#DDCB72';
var SER='Georgia,"Times New Roman",serif',SAN='system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif';
function wrap(t,font,max,lines){x.font=font;var w=String(t).split(/\s+/),o=[],l='';
  for(var i=0;i<w.length;i++){var k=l?l+' '+w[i]:w[i];if(x.measureText(k).width>max&&l){o.push(l);l=w[i]}else l=k}
  if(l)o.push(l);if(o.length>lines){o=o.slice(0,lines);o[lines-1]=o[lines-1].replace(/.{2}$/,'…')}return o}
function spaced(t,px,y,font,color,gap){x.font=font;x.fillStyle=color;var c=px;for(var i=0;i<t.length;i++){x.fillText(t[i],c,y);c+=x.measureText(t[i]).width+gap}return c}
function draw(logo){
  x.fillStyle=PAPER;x.fillRect(0,0,W,H);
  x.fillStyle=INK;x.fillRect(0,0,W,190);
  if(logo){var lh=96,lw=logo.width*lh/logo.height;x.drawImage(logo,64,47,lw,lh)}
  else{x.fillStyle=GOLD;x.font='600 44px '+SAN;x.fillText('Sabor Voyage',64,112)}
  x.textBaseline='alphabetic';
  var lab='PROPOSITION DE MISSION',f='600 26px '+SAN;x.font=f;var lw2=0;for(var i=0;i<lab.length;i++)lw2+=x.measureText(lab[i]).width+5;
  spaced(lab,W-64-lw2,106,f,GOLD,5);
  var y=330;x.fillStyle=INK;
  wrap(P.title,'400 86px '+SER,W-128,3).forEach(function(l){x.font='400 86px '+SER;x.fillText(l,64,y);y+=96});
  y+=30;
  [[P.when,P.where],[P.pax,P.kind]].forEach(function(r){
    x.fillStyle=INK;x.font='600 38px '+SAN;x.fillText(wrap(r[0],x.font,W-128,1)[0]||'',64,y);y+=50;
    x.fillStyle=MUT;x.font='400 34px '+SAN;x.fillText(wrap(r[1],x.font,W-128,1)[0]||'',64,y);y+=74;
  });
  var fy=H-330;x.fillStyle=LINE;x.fillRect(0,fy,W,2);
  spaced('MONTANT VERSÉ',64,fy+92,'600 26px '+SAN,MUT,4);
  x.fillStyle=INK;x.font='400 132px '+SER;x.fillText(P.price,64,fy+222);var pw=x.measureText(P.price).width;
  x.font='600 34px '+SAN;x.fillText('MAD',64+pw+16,fy+222);
  x.fillStyle=MUT;x.font='400 30px '+SAN;x.fillText('Scannez pour voir et accepter',64,fy+280);
  var M=P.qr,n=M.length,box=250,pad=16,cell=Math.floor((box-2*pad)/n),q=cell*n,bx=W-64-box,by=fy+44;
  x.fillStyle='#fff';x.fillRect(bx,by,box,box);x.fillStyle=INK;var ox=bx+(box-q)/2,oy=by+(box-q)/2;
  for(var r=0;r<n;r++)for(var c=0;c<n;c++)if(M[r][c])x.fillRect(ox+c*cell,oy+r*cell,cell,cell);
}
draw(null);
var im=new Image();im.onload=function(){draw(im)};im.src='/assets/logo-v2.png';
function blob(cb){try{cv.toBlob(cb,'image/png')}catch(e){cb(null)}}
function flash(b,t){var o=b.textContent;b.textContent=t;setTimeout(function(){b.textContent=o},1800)}
document.getElementById('ptn-cp').addEventListener('click',function(){var b=this;
  (navigator.clipboard?navigator.clipboard.writeText(P.url):Promise.reject()).then(function(){flash(b,'Lien copié')},function(){
    var i=document.createElement('input');i.value=P.url;document.body.appendChild(i);i.select();var ok=false;try{ok=document.execCommand('copy')}catch(e){}i.remove();flash(b,ok?'Lien copié':'Copie impossible')})});
document.getElementById('ptn-dl').addEventListener('click',function(e){e.preventDefault();
  blob(function(bl){if(!bl)return;var a=document.createElement('a');a.href=URL.createObjectURL(bl);a.download=P.file;document.body.appendChild(a);a.click();a.remove();setTimeout(function(){URL.revokeObjectURL(a.href)},4000)})});
document.getElementById('ptn-wa').addEventListener('click',function(){
  var wa=function(){window.open('https://wa.me/?text='+encodeURIComponent(P.msg),'_blank','noopener')};
  blob(function(bl){
    var f=bl&&window.File?new File([bl],P.file,{type:'image/png'}):null;
    if(f&&navigator.canShare&&navigator.canShare({files:[f]}))navigator.share({files:[f],text:P.msg}).catch(function(e){if(!e||e.name!=='AbortError')wa()});
    else wa();
  })});
})();
