/* Shared behaviour for the Sabor Voyage mock-ups: photo viewer + booking sheet.
   Each version styles the .k-* classes itself. */
(function(){
const SV=window.SV;
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const mad=n=>window.CUR?CUR.mad(n):(Math.round(n*100)/100).toLocaleString(window.I18N?I18N.LOC:'fr-FR',{maximumFractionDigits:2})+' MAD';
const money=n=>window.CUR?CUR.show(n):mad(n);
const curNote=()=>window.CUR?'<p class="k-note cur-note">'+CUR.note()+'</p>':'';
const payAmt=n=>window.CUR?CUR.pay(n):mad(n);
const img=id=>id&&String(id).startsWith('p:')?(window.SV_MEDIA||'/_blob/')+encodeURIComponent(id.slice(2))+(window.SV_MEDIA?'.png':''):!id?'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==':String(id).startsWith('a:')?(window.SV_MEDIA||'/_blob/')+encodeURIComponent(id.slice(2))+(window.SV_MEDIA?'.jpg':''):(window.SV_IMG||'')+'img/'+encodeURIComponent(id)+'.jpg';
/* Source unique des montants à payer (en centimes entiers, comme le serveur : acompte = round(net × 30 / 100)).
   total = prix avant remise, disc = remise du code promo, mode = 'full' | 'dep'. */
const DEP=30;
function split(total,disc,mode){
  const t=Math.round(total*100),d=Math.round((disc||0)*100),net=t-d,dep=Math.round(net*DEP/100),due=mode==='dep'?dep:net;
  return {total:t/100,disc:d/100,net:net/100,dep:dep/100,due:due/100,rest:(net-due)/100,mode:mode==='dep'?'dep':'full'};
}
/* Bloc « à payer maintenant / solde » : se redessine avec le reste à chaque changement de formule */
function dueBox(s,cls,restTxt){
  return '<div class="'+cls+' k-due" data-due="'+s.due+'"><p class="k-d1"><span>À payer maintenant</span><b>'+payAmt(s.due)+'</b></p>'+(s.rest>0?'<p class="k-d2"><span>'+restTxt+'</span><b>'+payAmt(s.rest)+'</b></p>':'')+'</div>';
}
/* Sous-texte d'une formule de paiement : deux lignes claires (montant, puis à qui) */
function splitTxt(now,rest,who){
  return '<small class="k-sp"><span><i>'+payAmt(now)+'</i> maintenant</span><span><i>'+payAmt(rest)+'</i> '+who+'</span></small>';
}
/* Conditions non cochées : on amène la case à l'écran et on la met en évidence, sans bouger la mise en page */
function needOk(sel){
  const bx=[...document.querySelectorAll(sel||'.tok,.k-cgv')].find(x=>x.offsetParent);if(!bx)return;
  const inp=bx.querySelector('input'),still=matchMedia('(prefers-reduced-motion: reduce)').matches;
  bx.scrollIntoView({block:'center',behavior:still?'auto':'smooth'});
  bx.classList.remove('need');void bx.offsetWidth;bx.classList.add('need');
  setTimeout(()=>{try{inp.focus({preventScroll:true})}catch(e){}},still?0:350);
  if(!bx._need){bx._need=1;inp.addEventListener('change',()=>{if(inp.checked)bx.classList.remove('need')})}
}
const pad=n=>String(n).padStart(2,'0');
const iso=d=>d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate());
const addDays=(d,n)=>{const x=new Date(d);x.setDate(x.getDate()+n);return x};
const today=new Date();

/* ---------- photo viewer ---------- */
const lb=document.createElement('div');lb.className='k-lb';lb.hidden=true;
lb.innerHTML='<div class="k-lb-top"><span class="k-lb-t"></span><span class="k-lb-c"></span><button class="k-lb-x" aria-label="Fermer">✕</button></div><div class="k-lb-track" tabindex="0"></div><button class="k-lb-p" aria-label="Photo précédente">‹</button><button class="k-lb-n" aria-label="Photo suivante">›</button>';
document.body.appendChild(lb);
const track=lb.querySelector('.k-lb-track');let lbList=[];
function lbIndex(){return Math.round(track.scrollLeft/Math.max(1,track.clientWidth))}
function lbGo(i){i=Math.max(0,Math.min(lbList.length-1,i));track.children[i]?.scrollIntoView({behavior:'smooth',inline:'center',block:'nearest'})}
function lbCount(){lb.querySelector('.k-lb-c').textContent=(lbIndex()+1)+' / '+lbList.length}
track.addEventListener('scroll',()=>requestAnimationFrame(lbCount));
lb.querySelector('.k-lb-x').onclick=()=>{lb.hidden=true;document.body.classList.remove('k-lock')};
lb.querySelector('.k-lb-p').onclick=()=>lbGo(lbIndex()-1);
lb.querySelector('.k-lb-n').onclick=()=>lbGo(lbIndex()+1);
function openPhotos(list,title,start){
  lbList=list;lb.querySelector('.k-lb-t').textContent=title||'';
  track.innerHTML=list.map((p,i)=>'<figure><img src="'+img(p)+'" alt="'+esc(title)+', photo '+(i+1)+'" loading="lazy"></figure>').join('');
  lb.hidden=false;document.body.classList.add('k-lock');
  requestAnimationFrame(()=>{track.scrollLeft=(start||0)*track.clientWidth;lbCount();track.focus()});
}

/* ---------- booking sheet ---------- */
const bk=document.createElement('div');bk.className='k-bk';bk.hidden=true;
bk.innerHTML='<div class="k-bk-bg"></div><section class="k-bk-sheet" role="dialog" aria-modal="true" aria-labelledby="k-bk-h"><button class="k-bk-x" aria-label="Fermer">✕</button><div class="k-bk-body"></div></section>';
document.body.appendChild(bk);
const body=bk.querySelector('.k-bk-body');
let B={};
/* Aucun code promo sur les attractions : le bloc n'apparaît pas et aucune remise n'est calculée (le serveur refuse aussi). */
const noCode=it=>!!it&&(it.nocode!==undefined?!!it.nocode:it.t==='att');
const flNp=()=>B.kind==='acc'&&!!B.unit&&!!window.Flash&&!!stayP().np;   /* offre flash non cumulable : ni bloc ni remise de code promo */
const flNotes=()=>B.kind==='acc'&&B.unit&&window.Flash?Flash.notes(B.item.id,B.unit.id,B.a,B.b,B.n):[];
const famReq=()=>flNotes().some(x=>x.k==='fam');
const PRM=()=>window.Promo&&!(B.item&&noCode(B.item))&&!flNp()?window.Promo:null;
function closeBk(){bk.hidden=true;document.body.classList.remove('k-lock')}
bk.querySelector('.k-bk-x').onclick=closeBk;bk.querySelector('.k-bk-bg').onclick=closeBk;
document.addEventListener('keydown',e=>{
  if(e.key==='Escape'){if(!lb.hidden){lb.hidden=true;document.body.classList.remove('k-lock')}else if(!bk.hidden)closeBk()}
  if(!lb.hidden&&e.key==='ArrowRight')lbGo(lbIndex()+1);
  if(!lb.hidden&&e.key==='ArrowLeft')lbGo(lbIndex()-1);
});
const frd=s=>{const [y,m,d]=s.split('-');return d+'/'+m+'/'+y};
function blocksOf(r,u){return ((SV.cal||{})[r.id+'--'+u.id]||{}).blocks||[]}
function clash(r,u,a,b){return blocksOf(r,u).find(k=>k.a<b&&a<k.b)}
function firstFree(r,u){for(let i=14;i<200;i++){const a=iso(addDays(today,i)),b=iso(addDays(today,i+4));if(!clash(r,u,a,b))return [a,b]}return [iso(addDays(today,14)),iso(addDays(today,18))]}
function nights(){const a=new Date(B.a+'T12:00'),b=new Date(B.b+'T12:00');return Math.max(1,Math.round((b-a)/864e5))}
function pxDoc(){return (window.SV&&SV.px||{})[B.item.id+'--'+B.unit.id]||{}}
/* séjour : offres flash nuit par nuit (flash.js), comme le serveur */
function stayP(){return window.Flash?Flash.stay(B.item.id,B.unit.id,pxDoc(),B.unit.p,B.a,B.b,B.n):PX.stay(pxDoc(),B.unit.p,B.a,B.b)}
function total(){
  if(B.kind==='acc')return stayP().total;
  if(B.kind==='exc')return etotal(B.item,B.mode,B.d,B.n).total;
  return null;
}
const ARR=[];for(let h=15;h<24;h++)ARR.push(String(h).padStart(2,'0')+':00',String(h).padStart(2,'0')+':30');ARR.push('00:00');
function openBooking(kind,item,unit,avail,cal){
  if(kind==='exc'&&item&&item.soldout)return;
  B={kind,item,unit,mode:kind==='exc'&&+item.g?'grp':'',step:1,n:kind==='exc'?Math.max(+item.min||1,Math.min(2,+item.max||2)):2,pay:'full',a:iso(addDays(today,14)),b:iso(addDays(today,18)),d:iso(addDays(today,7)),from:'Aéroport Marrakech-Menara',to:'',name:'',tel:'',mail:''};
  if(kind==='acc'&&!unit)B.unit=item.units.find(u=>u.p)||item.units[0];
  if(kind==='acc'&&B.unit){const f=firstFree(item,B.unit);B.a=f[0];B.b=f[1]}
  if(kind==='exc'){
    {const fd=(()=>{for(let i=1;i<=30;i++){const d=iso(addDays(today,i));if(!exShut(item,d)&&flashOf(item,d))return d}return ''})();if(fd)B.d=fd}   /* offre flash proche : on ouvre sur le premier jour de l'offre */
    firstOpen();const me=B;
    /* places du jour : lues au moment de réserver, le formulaire se met à jour dès qu'elles arrivent */
    loadSeats(item).then(ok=>{if(!ok||B!==me||bk.hidden||B.step!==1)return;keepH();if(!B.dt)firstOpen();fitN();render()});
    if(cal)setTimeout(()=>{const b=body.querySelector('.cal-b[data-src]');b&&b.click()},60);
  }
  if(avail&&kind==='acc'&&window.Avail)B.step=0;
  render();bk.hidden=false;document.body.classList.add('k-lock');
  window.Stats&&Stats.bo(kind==='tr'?'tr':kind,item&&item.id,B.unit&&B.unit.id);
}
/* premier jour ouvert ; nombre de personnes ramené aux places libres ; texte de prise en charge gardé quand on redessine */
function firstOpen(){for(let i=0;i<400&&exShut(B.item,B.d);i++)B.d=iso(addDays(new Date(B.d+'T12:00'),1))}
/* privée : 4 au maximum, sauf `pmax` dans la fiche ; minimum privé `pmin` (même règle que le serveur, booking.php) */
const pMax=x=>+x.pmax>=1?Math.min(30,Math.round(+x.pmax)):Math.min(4,+x.max||20);
const minOf=(x,m)=>m==='priv'&&+x.pmin>=1?Math.round(+x.pmin):(+x.min||1);
function maxN(){if(B.kind!=='exc')return 20;const s=seatOf(B.item,B.d),m=B.mode==='priv'?pMax(B.item):(+B.item.max||20);return s&&s.l!=null&&!seatFull(B.item,B.d)?Math.min(m,s.l):m}
function fitN(){if(B.kind==='exc')B.n=Math.max(minOf(B.item,B.mode),Math.min(B.n,maxN()))}
function keepH(){const i=body.querySelector('#k-h');if(i)B.h=i.value}
function field(label,id,html){return '<label class="k-f" for="'+id+'"><span>'+label+'</span>'+html+'</label>'}
function summary(){
  const t=total();
  if(t==null)return '<div class="k-sum"><div class="k-row"><span>Prix</span><b>Envoyé par l\'agence</b></div><p class="k-note">Pour les transferts, nous confirmons le prix selon le trajet et le véhicule, puis vous recevez le lien de paiement.</p></div>';
  const dd0=PRM()?Promo.disc(t,B.kind,B.pay):0,S=split(t,dd0,B.pay),dep=split(t,dd0,'dep').dep;
  const st=B.kind==='acc'?stayP():null;
  const line=B.kind==='acc'?(st.same?money(st.nights[0]?st.nights[0].p:B.unit.p)+' × '+st.n+' nuit'+(st.n>1?'s':''):st.n+' nuit'+(st.n>1?'s':'')+' · moyenne '+money(st.avg)+' / nuit'):money(eprice(B.item,B.mode,B.d).price)+' × '+B.n+' personne'+(B.n>1?'s':'');
  const ex=B.kind==='exc'?etotal(B.item,B.mode,B.d,B.n):null,fx=ex&&ex.fix;
  const rows=fx?(fx.n?'<div class="k-row"><span>'+fixTxt(fx,1)+'</span><b>'+money(ex.price)+'</b></div><div class="k-row"><span><span>Frais pour les voyageurs supplémentaires</span><small>'+fx.n+' × '+money(fx.extra)+'</small></span><b>'+money(fx.n*fx.extra)+'</b></div><div class="k-row"><span>Total</span><b>'+payAmt(t)+'</b></div>':'<div class="k-row"><span>'+fixTxt(fx,1)+'</span><b>'+payAmt(t)+'</b></div>'):'<div class="k-row"><span>'+line+'</span><b>'+payAmt(t)+'</b></div>';
  const ft=st&&st.flash?'<div class="k-row k-fl"><span>'+'Offre flash'+'</span><b><s>'+money(st.normal)+'</s> <span class="k-now">'+money(st.total)+'</span></b></div>':'';
  const fn=flNotes().map(x=>x.k==='tr'?'<div class="k-row k-fl0"><span>'+esc(x.t)+'</span><b>'+money(0)+'</b></div>':'<p class="k-note k-fn">'+esc(x.t)+'</p>').join('');
  return '<div class="k-sum">'+ft+rows+fn+
   (window.Pay?Pay.methodsHtml():'')+'<fieldset class="k-pay"><legend>Paiement</legend>'+
   '<label class="k-opt'+(B.pay==='full'?' on':'')+'"><input type="radio" name="kpay" value="full"'+(B.pay==='full'?' checked':'')+'><span><b>Tout payer maintenant</b><small>'+payAmt(t)+' par carte</small></span></label>'+
   '<label class="k-opt'+(B.pay==='dep'?' on':'')+'"><input type="radio" name="kpay" value="dep"'+(B.pay==='dep'?' checked':'')+'><span><b>Acompte de 30 %</b>'+splitTxt(dep,t-dep,'sur place')+'</span></label></fieldset>'+curNote()+dueBox(S,'k-duebox','Reste à payer sur place')+'</div>';
}
function render(){
  const it=B.item,t=total();
  if(B.step===0){Avail.view(body,B,()=>{B.step=1;render();bk.querySelector('.k-bk-sheet').scrollTop=0});return}
  let h='';
  const title=B.kind==='acc'?it.name:B.kind==='exc'?it.n:'Transfert privé';
  if(B.step===1){
    h+='<p class="k-kick">Réservation</p><h2 id="k-bk-h">'+esc(title)+'</h2>';
    if(B.kind==='acc'){
      h+=field('Appartement','k-u','<select id="k-u">'+it.units.map((u,i)=>'<option value="'+i+'"'+(u===B.unit?' selected':'')+'>'+esc(u.n)+(u.p?' · '+money(u.p)+' / nuit':'')+'</option>').join('')+'</select>');
      h+='<div class="k-2">'+Cal.btnRange('a',B.a,'Arrivée')+Cal.btnRange('b',B.b,'Départ')+'</div>';
      h+=field('Heure d\'arrivée','k-ar','<select id="k-ar">'+ARR.map(t=>'<option value="'+t+'"'+(t===(B.arr||'15:00')?' selected':'')+'>'+t.replace(':','h')+'</option>').join('')+'</select>')+'<p class="k-note">Arrivée à partir de 15 h 00, départ avant 11 h 00.</p>';
    }else if(B.kind==='exc'){
      if(+it.g)h+='<div class="k-f"><span>Formule</span><div class="k-mode" role="group">'+[['grp','En groupe',it.g,'Vous partagez la sortie avec d\'autres voyageurs.'],['priv','Privée',it.p,'Rien que pour vous, jusqu\'à '+(+it.pmax>=1?pMax(it):4)+' personnes.']].map(m=>{const e=eprice(it,m[0],B.d),pf=eprice(it,'priv',B.d).fix;return '<button type="button" data-mode="'+m[0]+'" class="'+(B.mode===m[0]?'on':'')+'" aria-pressed="'+(B.mode===m[0])+'"><b>'+m[1]+'</b><em>'+money(e.price)+'</em>'+(e.fix?'<small>'+fixNote(e.fix)+'</small>':pf?'<small>Par personne</small>':'')+'<small>'+m[3]+'</small></button>'}).join('')+'</div></div>';
      h+='<div class="k-2">'+'<div class="k-f"><span>Date</span>'+Cal.date('id="k-d"',B.d,{min:iso(today),src:'exc:'+it.id})+calNote(it,B.mode)+'</div>'+
      '<div class="k-f"><span>Personnes</span><div class="k-step"><button type="button" data-n="-1" aria-label="Une personne de moins">−</button><output>'+B.n+'</output><button type="button" data-n="1" aria-label="Une personne de plus">+</button></div>'+(B.kind==='exc'&&+it.min>1?'<p class="k-note">Cette sortie se réserve à partir de '+(+it.min)+' personnes.</p>':'')+'</div></div>'+placeHtml(it,B.d)+seatHtml(it,B.d)+flashHtml(it,B.d);
      if(it.pick==='geo')h+='<div class="k-f"><label for="k-h"><span>Prise en charge et retour</span></label><div class="k-ac"><input id="k-h" autocomplete="off" role="combobox" aria-expanded="false" placeholder="Votre hôtel, riad ou adresse à Marrakech" value="'+esc(B.h||'')+'"><ul class="tb-list k-list" role="listbox" hidden></ul></div></div><p class="k-err" id="k-pe" role="alert" hidden></p>';
      else h+=field('Hôtel ou riad de prise en charge','k-h','<input id="k-h" placeholder="Nom de l\'hôtel ou adresse" value="'+esc(B.h||'')+'">');
      if(it.slots&&it.slots.length)h+='<fieldset class="k-pay k-slots"><legend>Horaire</legend>'+it.slots.map(sl=>'<label class="k-opt'+(B.slot===sl[0]?' on':'')+'"><input type="radio" name="kslot" value="'+esc(sl[0])+'"'+(B.slot===sl[0]?' checked':'')+'><span><b>'+esc(sl[1])+'</b></span></label>').join('')+'<p class="k-err" id="k-se" role="alert" hidden></p></fieldset>';
    }else{
      h+=field('Départ','k-fr','<input id="k-fr" value="'+esc(B.from)+'">')+field('Arrivée','k-to','<input id="k-to" placeholder="Hôtel, riad, ville" value="'+esc(B.to)+'">');
      h+='<div class="k-2">'+'<div class="k-f"><span>Date</span>'+Cal.date('id="k-d"',B.d,{min:iso(today)})+'</div>'+
      '<div class="k-f"><span>Passagers</span><div class="k-step"><button type="button" data-n="-1" aria-label="Un passager de moins">−</button><output>'+B.n+'</output><button type="button" data-n="1" aria-label="Un passager de plus">+</button></div></div></div>';
      h+=field('Numéro de vol (facultatif)','k-v','<input id="k-v" placeholder="ex. AT 801">');
    }
    const c=B.kind==='acc'&&B.unit?clash(it,B.unit,B.a,B.b):null;
    if(c&&window.Stats)Stats.err('Ce logement est déjà réservé',{x:B.a});
    if(c)h+='<p class="k-err">Ce logement est déjà réservé du '+frd(c.a)+' au '+frd(c.b)+'. Choisissez d\'autres dates ou un autre appartement.</p>';
    h+=summary()+(B.kind==='exc'&&!exClosed(it,B.d)&&seatFull(it,B.d)?'<p class="k-err">Complet ce jour-là. Choisissez une autre date.</p>':'')+(B.kind==='exc'&&exClosed(it,B.d)?'<p class="k-err">Cette sortie n\'est pas proposée ce jour-là. Choisissez une autre date.</p>':'')+'<button class="k-go" data-go="2"'+(c||(B.kind==='exc'&&exShut(it,B.d))?' disabled':'')+'>Continuer</button>';
  }else if(B.step===2){
    h+='<p class="k-kick">Vos coordonnées</p><h2 id="k-bk-h">'+esc(title)+'</h2>';
    h+=field('Nom complet','k-nm','<input id="k-nm" autocomplete="name" value="'+esc(B.name)+'">')+'<div class="k-f"><span id="k-tl-l">Téléphone (WhatsApp)</span><div class="ttel">'+(window.Phone?Phone.html({name:'kcc',value:B.cc||'+212',iso:B.iso}):'')+'<input id="k-tl" type="tel" autocomplete="tel-national" inputmode="tel" aria-labelledby="k-tl-l" placeholder="6 12 34 56 78" value="'+esc(B.num||'')+'"></div></div>'+field('E-mail','k-ml','<input id="k-ml" type="email" autocomplete="email" value="'+esc(B.mail)+'">');
    const dd=t==null||!PRM()?0:Promo.disc(t,B.kind,B.pay),S2=t==null?null:split(t,dd,B.pay),net=S2&&S2.net,amt=S2&&S2.due;
    if(t!=null&&PRM()){Promo.attach({kind:B.kind,item:B.item&&B.item.id,extra:()=>B.kind==='acc'&&B.unit?{unit:B.unit.id,a:B.a,b:B.b,n:B.n}:{},email:()=>{const e=body.querySelector('#k-ml');return e?e.value:B.mail},redraw:()=>{readContact();render()}});
      h+=Promo.html(B.kind,B.pay);
      if(dd)h+='<p class="k-drow"><span>Total</span><b>'+payAmt(t)+'</b></p><p class="k-drow d"><span>Remise (code promo)</span><b>−'+payAmt(dd)+'</b></p><p class="k-drow"><span>Nouveau total</span><b>'+payAmt(net)+'</b></p>'}
    if(S2)h+=dueBox(S2,'k-duebox','Reste à payer sur place');
    if(B.kind==='exc'&&B.item.slots&&B.slot){const sl=B.item.slots.find(x=>x[0]===B.slot);h+='<div class="k-row"><span>Horaire</span><b>'+esc(sl?sl[1]:'')+'</b></div>'}
    if(B.kind==='exc'&&B.item.pick==='geo'&&B.h)h+='<div class="k-row"><span>Prise en charge</span><b class="notranslate">'+esc(B.h)+'</b></div>';
    if(B.kind==='acc')h+='<div class="k-row"><span>Heure d\'arrivée</span><b>'+(B.arr||'15:00').replace(':','h')+'</b></div><p class="k-note">Arrivée à partir de 15 h 00, départ avant 11 h 00.</p>';
    if(famReq())h+='<label class="k-cgv k-fam"><input type="checkbox" id="k-fam"'+(B.fam?' checked':'')+'><span>Offre réservée aux familles et aux couples mariés : je confirme être concerné(e).</span></label>';
    h+='<label class="k-cgv"><input type="checkbox" id="k-ok"'+(B.ok?' checked':'')+'><span>J\'ai lu et j\'accepte les <a href="/conditions" data-cgv>conditions générales de vente</a>.</span></label>';
    h+='<p class="k-cd"><a href="/conditions/'+(B.kind==='acc'?'logement':'excursion')+'">Conditions de ce service</a></p>';
    h+='<p class="k-err"'+(B.perr?'':' hidden')+' role="alert">'+esc(B.perr||'')+'</p>';
    h+='<button class="k-go" data-go="3">'+(amt==null?'Envoyer la demande':'Payer '+payAmt(amt)+' par carte')+'</button><p class="k-note">Paiement sur la page sécurisée Payzone, validé par 3-D Secure. Visa, Mastercard et cartes marocaines.</p><button class="k-back" data-go="1">Retour</button>';
  }else{
    h+='<div class="k-done"><div class="k-tick" aria-hidden="true">…</div><h2 id="k-bk-h">Redirection vers le paiement sécurisé</h2><p>Nous vous envoyons sur la page de paiement Payzone. Ne fermez pas cette fenêtre.</p></div>';
  }
  body.innerHTML=h;flashTick();
}
function readContact(){
  const g=id=>body.querySelector(id);if(!g('#k-nm'))return;
  B.name=g('#k-nm').value.trim();B.num=g('#k-tl').value.trim();
  {const h=g('[data-c=kcc]');B.cc=h?h.value:'';B.iso=h?h.dataset.iso:'';B.tel=B.num?(B.cc?B.cc+' ':'')+B.num.replace(/^0+/,''):''}
  B.mail=g('#k-ml').value.trim();const ok=g('#k-ok');if(ok)B.ok=ok.checked;const fm=g('#k-fam');if(fm)B.fam=fm.checked;
}
/* Prise en charge « lieu Google » : liste de propositions (catalogue puis Google), le client doit en choisir une */
const pkErr=t=>{const e=body.querySelector('#k-pe');if(e){e.textContent=t;e.hidden=!t}};
function pkHide(){const ul=body.querySelector('.k-list');if(ul)ul.hidden=true;const i=body.querySelector('#k-h');if(i)i.setAttribute('aria-expanded','false')}
function pkDraw(ul,res){
  ul._res=res;ul._i=-1;
  ul.innerHTML=res.map((l,i)=>'<li role="option" data-i="'+i+'"><span><b class="notranslate">'+esc(l.name)+'</b><small>'+esc(l.sub||l.city||'')+'</small></span></li>').join('');
  ul.hidden=!res.length;body.querySelector('#k-h').setAttribute('aria-expanded',String(!ul.hidden));
}
function pkShow(inp){
  const q=inp.value.trim(),ul=body.querySelector('.k-list');if(q.length<2){ul.hidden=true;return}
  const loc=(window.Loc?Loc.search(q,'Marrakech','',''):[]).filter(l=>l.type!=='air'&&l.type!=='rail'&&l.type!=='port').slice(0,4);
  pkDraw(ul,loc);
  if(q.length>=3&&window.Geo){clearTimeout(inp._t);inp._t=setTimeout(()=>{Geo.search(q,{lat:31.6295,lng:-7.9811}).then(x=>{
    if(inp.value.trim()!==q||!document.body.contains(inp))return;const seen=new Set(loc.map(r=>r.name.toLowerCase()));
    pkDraw(ul,[...loc,...x.filter(r=>!seen.has(r.name.toLowerCase())).slice(0,6)])}).catch(()=>{})},220)}
}
function pkPick(l){
  const inp=body.querySelector('#k-h');if(!inp)return;
  if(l.g&&l.lat==null){inp.value=l.name;pkHide();Geo.resolve(l).then(x=>{if(inp.value===l.name)pkPick(x)}).catch(()=>pkErr('Adresse introuvable, essayez une autre proposition.'));return}
  B.pk={id:l.id,name:l.name,city:l.city||'',type:l.type||'',lat:l.lat,lng:l.lng};B.h=l.name;inp.value=l.name;pkHide();pkErr('');
}
function pickCheck(btn){
  const se=body.querySelector('#k-se');
  if(B.item.slots&&!B.slot){if(se){se.textContent='Choisissez un horaire.';se.hidden=false}window.Stats&&Stats.err('horaire',{x:'exc'});return}
  if(B.item.pick!=='geo'){B.step=2;B.t0=Date.now();window.Stats&&(Stats.step('contact'),Stats.stay(B));render();bk.querySelector('.k-bk-sheet').scrollTop=0;return}
  const inp=body.querySelector('#k-h'),q=inp.value.trim();
  const go=()=>{B.step=2;B.t0=Date.now();window.Stats&&(Stats.step('contact'),Stats.stay(B));render();bk.querySelector('.k-bk-sheet').scrollTop=0};
  if(B.pk&&B.pk.lat!=null&&q===B.pk.name){go();return}
  if(!q){pkErr('Indiquez l\'adresse de votre hébergement.');inp.focus();return}
  btn.disabled=true;
  (async()=>{try{let p=window.Loc?Loc.search(q,'Marrakech','','')[0]:null;
    if(!p&&window.Geo){const x=await Geo.search(q,{lat:31.6295,lng:-7.9811});p=x[0]&&(x[0].lat!=null?x[0]:await Geo.resolve(x[0]))}
    if(p&&p.g&&p.lat==null)p=await Geo.resolve(p);
    if(!p){pkErr('Adresse introuvable : choisissez une proposition dans la liste.');window.Stats&&Stats.err('adresse introuvable',{x:'exc'});inp.focus();return}
    B.pk={id:p.id,name:p.name,city:p.city||'',type:p.type||'',lat:p.lat,lng:p.lng};B.h=p.name;go()}
   catch(_){pkErr('Adresse introuvable : choisissez une proposition dans la liste.');inp.focus()}finally{btn.disabled=false}})();
}
body.addEventListener('input',e=>{if(e.target.id==='k-h'&&B.item&&B.item.pick==='geo'){B.pk=null;B.h=e.target.value;pkErr('');pkShow(e.target)}});
body.addEventListener('focusin',e=>{if(e.target.id==='k-h'&&B.item&&B.item.pick==='geo')pkShow(e.target)});
body.addEventListener('focusout',e=>{if(e.target.id==='k-h')setTimeout(()=>{if(document.activeElement!==e.target)pkHide()},160)});
body.addEventListener('mousedown',e=>{if(e.target.closest('.k-list'))e.preventDefault()});
body.addEventListener('keydown',e=>{const i=e.target;if(i.id!=='k-h'||!B.item||B.item.pick!=='geo')return;const ul=body.querySelector('.k-list'),items=[...ul.querySelectorAll('li[data-i]')];
  if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();if(ul.hidden)pkShow(i);ul._i=Math.max(0,Math.min(items.length-1,(ul._i??-1)+(e.key==='ArrowDown'?1:-1)));items.forEach((x,n)=>x.classList.toggle('on',n===ul._i))}
  else if(e.key==='Enter'&&!ul.hidden&&items.length){e.preventDefault();pkPick(ul._res[Math.max(0,ul._i)])}else if(e.key==='Escape')pkHide()});
body.addEventListener('click',e=>{
  const li=e.target.closest('.k-list li[data-i]');if(li){const ul=li.parentNode;pkPick(ul._res[+li.dataset.i]);return}
  const rg=e.target.closest('[data-cal=range]');
  if(rg){e.preventDefault();const role=rg.dataset.role,it=B.item,u=B.unit;
    Cal.range({anchor:rg,a:B.a,b:B.b,min:iso(today),focus:role,
      blocked:d=>!!clash(it,u,d,iso(addDays(new Date(d+'T12:00'),1))),
      back:()=>body.querySelector('[data-cal=range][data-role='+role+']'),
      onDone:(a,b)=>{B.a=a;B.b=b;render()}});return}
  if(e.target.closest('.cal-w'))return;
  const md=e.target.closest('[data-mode]');if(md){B.mode=md.dataset.mode;fitN();render();return}
  const s=e.target.closest('[data-n]');if(s){B.n=Math.max(B.kind==='exc'?minOf(B.item,B.mode):1,Math.min(maxN(),B.n+ +s.dataset.n));render();return}
  if(e.target.closest('[data-close]')){closeBk();return}
  const g=e.target.closest('[data-go]');if(!g)return;
  const to=+g.dataset.go;
  if(B.step===1&&to===2&&B.kind==='exc'&&(B.item.pick==='geo'||B.item.slots)){pickCheck(g);return}
  if(B.step===2&&to===3){readContact();
    const er=body.querySelector('.k-err');
    const S=window.Stats;
    if(!B.name||!B.tel){er.textContent='Indiquez votre nom et un téléphone.';er.hidden=false;S&&Stats.err(B.name?'Indiquez un numéro de téléphone.':'Indiquez votre prénom et votre nom.',{x:'contact'});return}
    {const pb=window.Phone?Phone.problem(B.iso||'MA',B.num,B.cc||'+212'):'';if(pb){er.textContent=pb;er.hidden=false;S&&Stats.err(pb,{x:'contact'});return}}
    if(famReq()&&!B.fam){er.textContent='Cochez la case : offre réservée aux familles et aux couples mariés.';er.hidden=false;S&&Stats.err('offre familles',{x:'contact'});needOk('.k-fam');return}
    if(!B.ok){er.textContent='Cochez la case des conditions générales pour continuer.';er.hidden=false;S&&Stats.err('conditions générales',{x:'contact'});needOk();return}
    if(PRM()&&Promo.unapplied()){er.textContent='Appliquez votre code promo, ou videz le champ.';er.hidden=false;return}
    if(PRM()&&Promo.blocked(B.pay)){er.textContent='Ce code n\'est valable que si vous payez tout maintenant. Choisissez « Tout payer maintenant ».';er.hidden=false;return}
    B.perr='';B.step=3;render();S&&Stats.step('go');
    const P={kind:B.kind,pay:B.pay,expect:split(total(),PRM()?Promo.disc(total(),B.kind,B.pay):0,B.pay).net,expect_due:split(total(),PRM()?Promo.disc(total(),B.kind,B.pay):0,B.pay).due,promo:PRM()?Promo.code(B.kind):'',customer:{name:B.name,email:B.mail,phone:B.tel},accepted:true,lang:window.I18N?I18N.L:'fr',el:Date.now()-(B.t0||Date.now()),website:''};
    if(B.kind==='acc')Object.assign(P,{item:B.item.id,unit:B.unit.id,a:B.a,b:B.b,arr:B.arr||'15:00',n:B.n,fam_ok:famReq()&&B.fam?1:0});else Object.assign(P,{item:B.item.id,d:B.d,n:B.n,hotel:B.h||'',...(B.item.slots?{slot:B.slot||''}:{}),...(B.item.pick==='geo'&&B.pk?{pickup:B.pk}:{}),mode:B.mode||''});
    if(S)Stats.pay(P);
    Pay.start(P).then(r=>{if(!r.ok){if(B.kind==='exc')loadSeats(B.item);B.perr=Pay.errText(r);S&&Stats.err(B.perr,{x:'pay'});B.step=2;render();const er=body.querySelector('.k-err');if(er){er.scrollIntoView({block:'center'});er.setAttribute('tabindex','-1');er.focus({preventScroll:true})}}});
    return}
  if(to===2){B.t0=Date.now();window.Stats&&(Stats.step('contact'),Stats.stay(B))}
  B.step=to;render();bk.querySelector('.k-bk-sheet').scrollTop=0;
});
body.addEventListener('change',e=>{
  const id=e.target.id;
  if(id==='k-u')B.unit=B.item.units[+e.target.value];
  if(id==='k-a'){B.a=e.target.value;if(B.b<=B.a)B.b=iso(addDays(new Date(B.a+'T12:00'),1))}
  if(id==='k-b')B.b=e.target.value>B.a?e.target.value:B.b;
  if(id==='k-ar'){B.arr=e.target.value;return}
  if(id==='k-d'){B.d=e.target.value;B.dt=1;fitN()}
  if(e.target.name==='kslot'){B.slot=e.target.value;body.querySelectorAll('.k-slots .k-opt').forEach(l=>l.classList.toggle('on',l.contains(e.target)));const se=body.querySelector('#k-se');if(se)se.hidden=true;return}
  if(id==='k-h'){if(B.item.pick!=='geo')B.h=e.target.value;return}   /* un texto no redibuja: si no, el primer toque en «Continuer» solo cierra el teclado y se pierde */
  if(id==='k-fr'||id==='k-to'){if(id==='k-fr')B.from=e.target.value;else B.to=e.target.value;return}
  if(e.target.name==='kpay')B.pay=e.target.value;
  if(id==='k-ok'){B.ok=e.target.checked;return}
  if(id==='k-fam'){B.fam=e.target.checked;return}
  if(B.step!==1)return;
  render();
});

/* ---------- small helpers for the pages ---------- */
function allPhotos(r){return r.units.flatMap(u=>u.ph)}
function findAcc(id){return SV.acc.find(r=>r.id===id)}
/* Prix d'une excursion ou attraction : la promotion fixe (sans code) s'applique si elle est activée et dans sa période.
   Même règle que exc_price() côté serveur, qui est celle qui compte au paiement. */
/* Excursions et attractions : prix par défaut de la fiche, ou prix du jour / de la saison du calendrier (docs px « x-… », comme exc_day_base() côté serveur).
   Avec une date : le prix de ce jour. Sans date : le plus bas des 12 prochains mois, c'est le « à partir de » des fiches. */
function exBase(x,m,d){
  const g=+x.g||0,p=+x.p||0,def=m==='grp'&&g?g:m==='priv'?p:(g?Math.min(p,g):p);
  if(!window.PX||!window.SV||!SV.px)return def;
  const ks=m==='grp'&&g?['grp']:(m==='priv'||!g)?['priv']:['grp','priv'];
  const night=(k,dd)=>{const b=k==='grp'?g:p,doc=SV.px['x-'+x.id+(k==='grp'?'-g':'')+'--u'];return doc?PX.night(doc,b,dd,false).p:b};
  const one=dd=>Math.min(...ks.map(k=>night(k,dd)));
  if(d)return one(d)||def;
  let b=Infinity;for(let i=0;i<366;i++){const dd=iso(addDays(today,i));if(exClosed(x,dd))continue;const v=one(dd);if(v>0&&v<b)b=v}   // un jour fermé ne donne pas le « à partir de »
  return isFinite(b)?b:def;
}
/* Jour fermé par l'équipe (doc px de la formule unique/privée, liste off) : le serveur le refuse aussi. */
function exClosed(x,d){const doc=window.SV&&SV.px&&SV.px['x-'+x.id+'--u'];return !!(doc&&doc.off&&doc.off[d])}
/* Places par jour (x.lim) : le serveur donne le nombre exact quand il en reste 20 ou moins, un pourcentage quand la moitié est prise.
   Sans réponse du serveur, rien ne s'affiche ; de toute façon le serveur refuse au-delà des places. */
const SEATS={};
function loadSeats(x){
  if(!x||!(x.lim||x.pl))return Promise.resolve(false);
  return fetch((window.SV_API||'')+'/api/places?exc='+encodeURIComponent(x.id),{credentials:'omit',cache:'no-store'}).then(r=>r.ok?r.json():Promise.reject()).then(j=>{SEATS[x.id]={z:j.z||{},d:j.d||{},pl:j.pl||null};return true}).catch(()=>false);
}
function seatOf(x,d){const s=x&&x.lim&&SEATS[x.id];return s?s.d[d]||s.z:null}
function seatFull(x,d){const s=seatOf(x,d);return !!s&&s.l!=null&&s.l<Math.max(1,+x.min||1)}
/* Lieu du jour (fiche avec `pl`) : le serveur ne liste que les jours où il change. a = lieu de remplacement, x = aucun lieu libre (jour fermé). */
function placeOf(x,d){const s=x&&x.pl&&SEATS[x.id],p=s&&s.pl;return p?p.d[d]||'':''}
function exShut(x,d){return exClosed(x,d)||seatFull(x,d)||placeOf(x,d)==='x'}
function placeHtml(x,d){
  const s=x&&x.pl&&SEATS[x.id],p=s&&s.pl;if(!p||exShut(x,d))return '';
  return placeOf(x,d)==='a'?'<p class="k-seat few" role="status"><span>Ce jour-là, l\'atelier a lieu à</span> <b class="notranslate">'+esc(p.a)+'</b>.</p>':'<p class="k-seat" role="status"><span>Lieu</span> : <b class="notranslate">'+esc(p.m)+'</b></p>'}
function seatHtml(x,d){
  const s=seatOf(x,d);if(!s||exShut(x,d))return '';
  const t=s.l!=null&&s.l<10?(s.l===1?'Plus qu\'une place ce jour-là.':'Plus que '+s.l+' places ce jour-là.'):s.p?'Il reste environ '+s.p+' % des places ce jour-là.':'';
  return t?'<p class="k-seat'+(s.l!=null&&s.l<10?' few':'')+'" role="status">'+t+'</p>':'';
}
/* Jours moins chers que d'habitude : prix sous le prix le plus fréquent des 12 prochains mois. */
function cheapDays(x,m){
  const P={},c={};
  for(let i=0;i<366;i++){const d=iso(addDays(today,i));if(exShut(x,d))continue;const p=eprice(x,m,d).price;if(p>0){P[d]=p;c[p]=(c[p]||0)+1}}
  const ref=+Object.keys(c).sort((a,b)=>c[b]-c[a]||b-a)[0]||0,days={};let min=0;
  for(const d in P)if(P[d]<ref){days[d]=1;if(!min||P[d]<min)min=P[d]}
  return {days,min};
}
/* Annonce le calendrier avant de l'ouvrir. */
function calNote(x,m){const c=cheapDays(x,m||(+x.g?'grp':'priv'));return '<p class="k-note k-cn">'+(c.min?'Certains jours dès '+money(c.min)+' : ouvrez le calendrier.':'Prix et disponibilité, jour par jour, dans le calendrier.')+'</p>'}
/* Offre flash du jour (window.Flash, s'il est chargé) : le prix vient déjà d'eprice ; ici, l'étiquette et le compte à rebours. */
function flashOf(x,d){try{const f=window.Flash&&Flash.of?Flash.of('exc',x.id,'',d):null;return f&&+f.pct>0&&(!f.until||+new Date(f.until)>Date.now())?f:null}catch(_){return null}}
function flashHtml(x,d){const f=exShut(x,d)?null:flashOf(x,d);return f?'<p class="k-flash"><b>Offre flash</b> <span class="notranslate">−'+Math.round(+f.pct)+' %</span>'+(f.until?' · <span>Se termine dans</span> <time class="notranslate" dir="ltr" data-until="'+esc(f.until)+'"></time>':'')+'</p>':''}
let flT=0;
function flashTick(){
  clearInterval(flT);const el=body.querySelector('.k-flash time[data-until]');if(!el)return;
  const p=n=>String(n).padStart(2,'0'),end=+new Date(el.dataset.until);
  const go=()=>{if(!el.isConnected||bk.hidden){clearInterval(flT);return}
    const s=Math.floor((end-Date.now())/1000);if(s<=0){clearInterval(flT);keepH();render();return}   // offre terminée : le prix normal revient à l'écran
    el.textContent=p(Math.floor(s/3600))+':'+p(Math.floor(s%3600/60))+':'+p(s%60)};
  go();flT=setInterval(go,1000);
}
/* Source du calendrier de date d'une excursion : jours fermés grisés, prix du jour sous le chiffre. */
window.CalSrc=function(s){
  const m=/^exc:(.+)$/.exec(s||'');if(!m)return null;const x=findExc(m[1]);if(!x)return null;
  const mode=()=>B.mode||'';
  const ch=cheapDays(x,mode()||(+x.g?'grp':'priv')),low=d=>{const s=seatOf(x,d);return !!(s&&s.l!=null&&s.l<10)};
  const keys=[];if(ch.min)keys.push(['cheap','Moins cher']);if(x.lim&&SEATS[x.id])keys.push(['low','Dernières places']);if(window.Flash&&Object.keys(Array(366).fill(0)).some(i=>flashOf(x,iso(addDays(today,+i)))))keys.push(['fl','Offre flash']);
  return {keys,mark:d=>(ch.days[d]?' cheap':'')+(low(d)?' low':'')+(flashOf(x,d)?' fl':''),closed:d=>exShut(x,d),price:d=>{const p=eprice(x,mode()||(+x.g?'grp':'priv'),d).price;return p?String(Math.round(p)):''},note:eprice(x,mode()||(+x.g?'grp':'priv'),'').fix?'Prix en MAD, selon le jour.':'Prix par personne en MAD, selon le jour.'};
};
/* Formule privée à prix fixe : `p` vaut pour 1 à `pn` personnes, `pe` par voyageur supplémentaire (exc_fix() côté serveur).
   Sans `pe` dans la fiche, le prix reste par personne. Jamais pour la formule en groupe ni pour le « à partir de » de deux formules. */
function exFix(x,m){
  if(+x.g>0&&m!=='priv')return null;
  if(x.pe==null||x.pe===''||!(+x.pe>=0))return null;
  return {incl:Math.max(1,Math.min(20,Math.round(+x.pn)||1)),extra:+x.pe,min:m==='priv'&&+x.pmin>=1?Math.round(+x.pmin):1};
}
function eprice(x,m,d){
  const base=exBase(x,m,d),pr=x.nocode===true?{}:(x.promo||{}),t=iso(new Date()),v=+pr.pct,f=exFix(x,m);
  const on=!!pr.on&&v>=1&&v<=90&&(!pr.from||t>=pr.from)&&(!pr.to||t<=pr.to),cut=n=>on?Math.round(n*(100-v)/100):n;
  const r={base,pct:on?v:0,price:cut(base),label:on?pr.label||'':'',fix:f?{incl:f.incl,extra:cut(f.extra),min:f.min}:null};
  /* offre flash (flash.js) : la meilleure remise, sans cumul avec la promotion fixe ; même règle que exc_price() côté serveur */
  const fl=d&&window.Flash?Flash.eprice(base,d,x.id,r.pct,r.price):null;
  if(fl){const k=fl.pct;r.pct=k;r.price=fl.price;r.flash=fl.id;r.label='';if(f)r.fix={incl:f.incl,extra:Math.round(f.extra*(100-k))/100}}
  return r;
}
/* Total pour n personnes : par personne, ou prix fixe + voyageurs supplémentaires. Même règle que exc_total() côté serveur. */
function etotal(x,m,d,n){
  const e=eprice(x,m,d);if(!e.fix)return {...e,total:e.price*n};
  const k=Math.max(0,n-e.fix.incl);return {...e,fix:{...e.fix,n:k},total:e.price+k*e.fix.extra};
}
/* « Prix pour 1 à 2 personnes » et « 200 MAD par voyageur supplémentaire » : deux textes courts, traduits par règle. */
function fixTxt(f,cap){return (cap?'Prix pour ':'pour ')+(f.min>1&&f.incl<=f.min?f.incl+' personnes':f.incl>1?'1 à '+f.incl+' personnes':'1 personne')}
function fixNote(f){return '<span>'+fixTxt(f,1)+'</span> · <span>'+money(f.extra)+' par voyageur supplémentaire</span>'}
function findExc(id){return SV.exc.find(x=>x.id===id)}
window.K={eprice,etotal,fixTxt,fixNote,split,dueBox,splitTxt,needOk,esc,money,payAmt,curNote,mad,img,iso,addDays,frd,openPhotos,openBooking,allPhotos,findAcc,findExc};
/* data-photos="acc:majorelle" | "unit:majorelle:2" | "exc:agafay", data-book="acc:id[:unit]" | "exc:id" | "tr" */
document.addEventListener('click',e=>{
  const p=e.target.closest('[data-photos]');
  if(p){e.preventDefault();const [k,id,u]=p.dataset.photos.split(':');
    if(k==='acc'){const r=findAcc(id);if(r)openPhotos(allPhotos(r),r.name,+(p.dataset.start||0))}
    else if(k==='unit'){const r=findAcc(id),un=r.units[+u];openPhotos(un.ph,r.name+' · '+un.n,+(p.dataset.start||0))}
    else if(k==='exc'){const x=findExc(id);openPhotos(x.ph,x.n,+(p.dataset.start||0))}
    return}
  const b=e.target.closest('[data-book]');
  if(b){e.preventDefault();const [k,id,u]=b.dataset.book.split(':');
    if(k==='acc'){const r=findAcc(id);if(r&&r.units.length)openBooking('acc',r,u!=null?r.units[+u]:null,b.hasAttribute('data-avail'))}
    else if(k==='exc'){const x=findExc(id);if(x&&!x.soldout)openBooking('exc',x,null,false,b.hasAttribute('data-days'))}
    else openBooking('tr',{});
  }
});
})();
