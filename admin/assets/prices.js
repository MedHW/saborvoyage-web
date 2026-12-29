/* Prix & saisons : grand calendrier des prix par nuit, avec un panneau à droite.
   Règle de calcul (voir px.js) : prix d'un jour > saison > prix de base de l'appartement. */
(function(){
const S=window.Store,{esc,money,iso,frd}=K,SV=()=>window.SV,root=document.getElementById('adm');
const clone=o=>JSON.parse(JSON.stringify(o));
const MONTHS=['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
const SEASON_COLORS=['#F2C94C','#E58E5A','#6FB7A3','#7FA6D9','#B58AD6','#D97F9C'];
const SRCN={airbnb:'Airbnb',booking:'Booking.com',autre:'Autre plateforme',manuel:'Bloqué à la main',site:'Réservé sur le site'};
const P={key:'',m:'',a:'',b:'',picking:false,price:'',weekend:false,targets:new Set(),season:null,sn:'',yr:false,base:'',sg:null};
const today=()=>iso(new Date());
const fd=s=>new Date(s+'T12:00:00').toLocaleDateString('fr-FR',{day:'numeric',month:'short'});
const fdy=s=>new Date(s+'T12:00:00').toLocaleDateString('fr-FR',{day:'numeric',month:'short',year:'numeric'});
const num=v=>{const n=parseFloat(String(v).replace(',','.').replace(/[^\d.]/g,''));return isFinite(n)?n:0};
const nm=n=>Math.round(n*100)/100;
const eur0=n=>(Math.round(n*100)/100).toLocaleString('fr-FR',{maximumFractionDigits:2})+' MAD';
function units(){const o=[];SV().acc.forEach(r=>r.units.forEach((u,i)=>o.push({r,u,i,key:r.id+'--'+u.id})));
  /* excursions et attractions : un calendrier par formule (clé « x- », même règle que exc_px_key() côté serveur) ; le prix par défaut est celui de la fiche */
  (SV().exc||[]).filter(x=>+x.p>0||+x.g>0).forEach(x=>{const two=+x.g>0;
    if(+x.g>0)o.push({att:1,x,mode:'grp',r:{id:x.id,name:x.n},u:{id:'g',n:'En groupe',p:+x.g},key:'x-'+x.id+'-g--u'});
    if(+x.p>0)o.push({att:1,x,mode:'priv',r:{id:x.id,name:x.n},u:{id:'p',n:two?'Privée':'Par personne',p:+x.p},key:'x-'+x.id+'--u'})});
  return o}
/* formule privée à prix fixe (champs pn et pe de la fiche, comme exFix() dans kit.js) : le prix du calendrier vaut pour 1 à pn personnes, pas par personne */
const fixN=u=>u&&u.att&&u.mode==='priv'&&u.x.pe!=null&&u.x.pe!==''&&+u.x.pe>=0?Math.max(1,Math.min(20,Math.round(+u.x.pn)||1)):0;
const perTxt=u=>{const n=fixN(u);return n?'pour '+(n>1?'1 à '+n+' personnes':'1 personne'):'par personne'};
const isAtt=()=>{const c=cur();return !!(c&&c.att)};
const NN=(n)=>isAtt()?(n>1?' jours':' jour'):(n>1?' nuits':' nuit');
function cur(){const L=units();return L.find(x=>x.key===P.key)||L[0]||null}
function docOf(key){const d=(SV().px||{})[key]||{};return {days:{...(d.days||{})},seasons:(d.seasons||[]).map(s=>({...s})),off:{...(d.off||{})},hist:(d.hist||[]).slice()}}
/* jours fermés d'une excursion : toujours rangés dans le doc de la formule privée/unique (le serveur lit celui-là) */
const offKey=u=>'x-'+u.x.id+'--u';
const closedOf=u=>u&&u.att?((SV().px||{})[offKey(u)]||{}).off||{}:{};
/* prix d'une nuit ; les logements reçoivent les hausses automatiques, les attractions non */
const RCPV=((window.SVBOOT||{}).role)==='reception';   // la réception voit les prix, pas le motif
const sgRules=()=>((SV().sg||{}).rules||[]);
const ntu=(u,doc,d)=>PX.night(doc,u.u.p,d,u.att?false:undefined);
function blocksOf(key){return ((SV().cal||{})[key]||{}).blocks||[]}
function busy(key,d){return blocksOf(key).find(k=>k.a<=d&&d<k.b)}
/* places réservées par jour (fiche avec « Places par jour ») : lues à l'ouverture de l'activité */
const OCC={};
function occOf(u){
  if(!u||!u.att||!(+u.x.cap>0))return null;
  const o=OCC[u.x.id];
  if(!o||Date.now()-o.t>60000){const old=o;OCC[u.x.id]={t:Date.now(),d:old?old.d:{},ok:!!(old&&old.ok)};
    fetch('/api/exc-places?exc='+encodeURIComponent(u.x.id),{cache:'no-store'}).then(r=>r.ok?r.json():Promise.reject()).then(j=>{OCC[u.x.id]={t:Date.now(),d:j.d||{},ok:true};
      const f=document.activeElement;if(cur()&&cur().x===u.x&&!(f&&root.contains(f)&&/^(INPUT|TEXTAREA)$/.test(f.tagName)))paint()}).catch(()=>{})}
  return OCC[u.x.id].ok?{cap:+u.x.cap,d:OCC[u.x.id].d}:null;
}
function range(a,b){const o=[];for(let d=a,i=0;d<=b&&i<400;d=PX.addD(d,1),i++)o.push(d);return o}
function sel(){if(!P.a)return null;const a=P.b&&P.b<P.a?P.b:P.a,b=P.b&&P.b>P.a?P.b:P.a;return {a,b}}
function colorOf(s,doc){const i=doc.seasons.findIndex(x=>x.id===s.id);return SEASON_COLORS[(i<0?0:i)%SEASON_COLORS.length]}
function toast(t){const e=root.querySelector('.sv-toast');if(!e)return;e.textContent=t;e.hidden=false;clearTimeout(toast.t);toast.t=setTimeout(()=>e.hidden=true,3800)}

/* ---------- calendar ---------- */
function monthGrid(u,doc){
  const [y,m]=P.m.split('-').map(Number),first=new Date(y,m-1,1),n=new Date(y,m,0).getDate(),off=(first.getDay()+6)%7,t=today(),sl=sel(),CL=closedOf(u),OC=occOf(u);
  let h='<div class="px-wd">'+['lun','mar','mer','jeu','ven','sam','dim'].map(x=>'<i>'+x+'</i>').join('')+'</div><div class="px-grid">'+'<span class="px-e"></span>'.repeat(off);
  for(let d=1;d<=n;d++){
    const s=P.m+'-'+String(d).padStart(2,'0'),nt=ntu(u,doc,s),bk=busy(P.key,s),past=s<t;
    const inR=sl&&s>=sl.a&&s<=sl.b,edge=sl&&(s===sl.a||s===sl.b);
    const sc=nt.k==='season'?colorOf(nt.s,doc):'',cl=!!CL[s];
    const tk=OC&&!past?+OC.d[s]||0:0,fu=OC&&tk>=OC.cap;
    h+='<button type="button" class="px-d'+(past?' past':'')+(inR?' in':'')+(edge?' edge':'')+(s===t?' today':'')+(nt.k==='day'?' perso':'')+(nt.k==='surge'?' hike':'')+(bk?' busy':'')+(cl?' closed':'')+'" data-px="day" data-d="'+s+'"'+(past?' disabled':'')+
       (sc?' style="--sc:'+sc+'"':'')+' aria-label="'+esc(fdy(s)+' : '+eur0(nt.p)+(bk?', occupé':'')+(cl?', fermé':'')+(OC&&!past?', '+tk+' places réservées sur '+OC.cap:''))+'"'+(inR?' aria-pressed="true"':'')+'>'+
      '<span class="n">'+d+'</span>'+(OC&&!past&&tk?'<span class="oc'+(fu?' full':'')+'">'+tk+'/'+OC.cap+'</span>':'')+
      '<b class="p">'+(nt.p?nm(nt.p).toLocaleString('fr-FR',{maximumFractionDigits:2}):'—')+'</b>'+
      (cl?'<em class="tg shut">Fermé</em>':fu?'<em class="tg shut">Complet</em>':nt.k==='season'?'<em class="tg" style="color:'+sc+'">'+esc(nt.s.n||'Saison')+'</em>':nt.k==='day'?'<em class="tg own">Prix modifié</em>':nt.k==='surge'?'<em class="tg hike" title="'+esc(nt.n||'Hausse')+'">+'+nt.pct+' %'+(nt.n&&!RCPV?' · '+esc(nt.n):'')+'</em>':'')+
      (bk?'<span class="bk b-'+esc(bk.src)+(bk.x?' b-ext':'')+'" title="'+esc(bk.x?'Réservation externe · '+bk.x:(SRCN[bk.src]||bk.src))+'">'+esc(bk.x?'Externe':(SRCN[bk.src]||'Occupé'))+'</span>':'')+
      '</button>';
  }
  return h+'</div>';
}
function stats(u,doc){
  if(u.att)return {occ:0,n:0,avg:0,rev:0};
  const [y,m]=P.m.split('-').map(Number),n=new Date(y,m,0).getDate();let occ=0,sum=0,rev=0;
  for(let d=1;d<=n;d++){const s=P.m+'-'+String(d).padStart(2,'0'),p=ntu(u,doc,s).p;sum+=p;if(busy(P.key,s)){occ++;rev+=p}}
  return {occ,n,avg:sum/n,rev};
}

/* ---------- side panel ---------- */
function histHtml(doc){
  const L=doc.hist.slice(0,8);
  if(!L.length)return '<p class="px-mute">Aucun changement enregistré pour '+(isAtt()?'cette activité':'cet appartement')+'.</p>';
  return '<ul class="px-hist">'+L.map(e=>'<li><b>'+esc(e.t||'Changement de prix')+'</b><span>'+(e.from!=null&&e.to!=null?esc(eur0(e.from))+' → '+esc(eur0(e.to))+' · ':'')+esc(e.at?fdy(e.at.slice(0,10))+' '+e.at.slice(11,16):'')+(e.by?' · '+esc(e.by):'')+'</span></li>').join('')+'</ul>';
}
function histBox(doc){return '<details class="px-more"><summary>Historique des changements'+(doc.hist.length?' ('+Math.min(doc.hist.length,8)+')':'')+'</summary>'+histHtml(doc)+'</details>'}
function overviewPanel(u,doc){
  const st=stats(u,doc),mt=MONTHS[+P.m.slice(5)-1];
  const ss=doc.seasons.map((s,i)=>'<li><button type="button" class="px-srow" data-px="season-edit" data-id="'+esc(s.id)+'" aria-label="Modifier la saison '+esc(s.n||'')+'"><span class="sw" style="background:'+SEASON_COLORS[i%SEASON_COLORS.length]+'"></span><span class="st"><b>'+esc(s.n||'Saison')+'</b><span>'+(s.yr?'Chaque année · ':'')+(s.yr?fd(s.a)+' → '+fd(s.b):fdy(s.a)+' → '+fdy(s.b))+'</span></span><strong>'+eur0(s.p)+'</strong></button></li>').join('');
  return '<section class="px-card"><h3>'+(u.att?'Prix par défaut':'Prix de base')+'</h3>'+
    '<div class="px-base"><input id="px-base" inputmode="decimal" value="'+esc(P.base!==''?P.base:u.u.p||'')+'" aria-label="'+(u.att?'Prix par défaut '+perTxt(u):'Prix de base par nuit')+'"><span>'+(u.att?(fixN(u)?'MAD':'MAD / personne'):'MAD / nuit')+'</span><button type="button" class="sv-btn" data-px="base-save"'+(S.canEdit?'':' disabled')+'>Enregistrer</button></div>'+
    '<p class="px-mute">'+(fixN(u)?'<span>Prix '+perTxt(u)+'.</span> <span>Voyageur supplémentaire : '+eur0(+u.x.pe)+', à régler dans la fiche.</span> <span>Appliqué aux jours sans saison ni prix modifié.</span>':u.att?'Prix par défaut de la fiche, par personne. Appliqué aux jours sans saison ni prix modifié.':'Appliqué aux nuits sans saison ni prix modifié.')+'</p></section>'+
    '<section class="px-card"><div class="px-h"><h3>Saisons</h3><button type="button" class="px-lk" data-px="season-new">+ Nouvelle saison</button></div>'+
    (ss?'<ul class="px-seasons">'+ss+'</ul>':'<p class="px-mute">Aucune saison. Choisissez des dates dans le calendrier, puis « Enregistrer ces dates comme saison ».</p>')+'</section>'+
    (u.att?'':'<section class="px-card"><h3 class="cap">'+mt+' '+P.m.slice(0,4)+'</h3><div class="px-kp"><div><small>Nuits occupées</small><b>'+st.occ+' / '+st.n+'</b></div><div><small>Revenu des nuits occupées</small><b>'+eur0(Math.round(st.rev))+'</b></div></div></section>')+
    (u.att||RCPV?'':sgCard())+
    histBox(doc);
}
function sgDates(r){return r.yr?'Chaque année · '+fd(r.a)+' → '+fd(r.b):fdy(r.a)+' → '+fdy(r.b)}
function sgForm(){
  const g=P.sg,r=g==='new'?{n:'',a:'',b:'',pct:30,yr:false,est:false,k:'ferie'}:sgRules().find(x=>x.id===g);if(!r)return '';
  return '<div class="px-sgf"><label class="px-lab" for="px-gn">Motif (visible ici seulement)</label><input class="px-in" id="px-gn" maxlength="80" value="'+esc(r.n)+'" placeholder="Ex. Vacances scolaires France, Aïd al-Adha">'+
    '<div class="px-sgd"><label>Du<input type="date" id="px-ga" value="'+esc(r.a)+'"></label><label>Au (nuit incluse)<input type="date" id="px-gb" value="'+esc(r.b)+'"></label></div>'+
    '<label class="px-lab" for="px-gp">Hausse sur le prix de base</label><div class="px-step"><input id="px-gp" inputmode="numeric" value="'+esc(r.pct)+'"><span>%</span></div>'+
    '<label class="px-chk"><input type="checkbox" id="px-gy"'+(r.yr?' checked':'')+'><span>Chaque année à ces dates</span></label>'+
    '<label class="px-chk"><input type="checkbox" id="px-ge"'+(r.est?' checked':'')+'><span>Dates estimées, à confirmer</span></label>'+
    '<div class="px-acts"><button type="button" class="sv-btn" data-px="sg-save"'+(S.canEdit?'':' disabled')+'>Enregistrer</button>'+(g!=='new'?'<button type="button" class="sv-btn ghost danger-t" data-px="sg-del">Supprimer</button>':'')+'<button type="button" class="sv-btn ghost" data-px="sg-x">Annuler</button></div></div>';
}
function sgCard(){
  const R=sgRules().slice().sort((a,b)=>(a.yr?'2000'+a.a.slice(4):a.a)<(b.yr?'2000'+b.a.slice(4):b.a)?-1:1);
  const rows=R.map(r=>'<li><button type="button" class="px-srow" data-px="sg-edit" data-id="'+esc(r.id)+'"><span class="sw sg-'+esc(r.k||'ferie')+'"></span><span class="st"><b>'+esc(r.n||'Hausse')+'</b><span>'+sgDates(r)+(r.est?' · estimée':'')+'</span></span><strong>+'+r.pct+' %</strong></button></li>').join('');
  return '<section class="px-card"><details class="px-more"'+(P.sg?' open':'')+'><summary>Hausses automatiques ('+R.length+')</summary>'+
    '<p class="px-mute">Chaque période majore le prix de base. Le plus fort pourcentage l\'emporte, sans cumul. Un prix modifié ou une saison passe avant. Les réservations déjà faites ne changent pas. Le site n\'affiche que le prix final.</p>'+
    (P.sg?sgForm():'<button type="button" class="px-lk" data-px="sg-new">+ Nouvelle hausse</button><ul class="px-seasons">'+rows+'</ul>')+'</details></section>';
}
function targetsHtml(){
  const L=units().filter(x=>!!x.att===isAtt()&&(!x.att||(x.mode===cur().mode&&fixN(x)===fixN(cur()))));if(L.length<2)return '';
  return '<details class="px-more"><summary>Appliquer aussi à d\'autres '+(isAtt()?'activités':'appartements')+'</summary><div class="px-tg">'+L.map(x=>'<label><input type="checkbox" data-px="tg" value="'+esc(x.key)+'"'+(P.targets.has(x.key)?' checked':'')+(x.key===P.key?' disabled':'')+'><span>'+esc(x.r.name)+(x.att?(x.x.g>0?' · '+esc(x.u.n):''):' · '+esc(x.u.n||'Appartement'))+'</span></label>').join('')+'</div></details>';
}
function selPanel(u,doc){
  const s=sel(),ds=range(s.a,s.b),N=ds.length,one=ds.length===1;
  const nts=ds.map(d=>ntu(u,doc,d)),ps=nts.map(x=>x.p),mn=Math.min(...ps),mx=Math.max(...ps),uni=mn===mx;
  const nb=ds.filter(d=>busy(P.key,d)).length;
  const ed=P.season&&P.season!=='new'?doc.seasons.find(x=>x.id===P.season):null,isS=!!P.season;
  const price=P.price!==''?P.price:(uni&&mn?String(mn):'');
  const head='<div class="px-sh"><div><small>'+(isS?(ed?'Modifier la saison':'Nouvelle saison'):(one?'Jour choisi':'Période choisie'))+'</small><h3>'+(one?fdy(s.a):fd(s.a)+' → '+fdy(s.b))+'</h3><span class="px-mute">'+N+NN(N)+(P.picking?' · cliquez le dernier jour':'')+'</span></div><button type="button" class="px-x" data-px="clear" aria-label="Fermer">✕</button></div>';
  const cur0='<p class="px-mute" style="margin:0">Prix actuel : <b>'+(uni?eur0(mn):eur0(mn)+' à '+eur0(mx))+'</b> '+(isAtt()?perTxt(u):'par nuit')+'</p>';
  const hk=[...new Map(nts.filter(x=>x.k==='surge').map(x=>['+'+x.pct+(x.n&&!RCPV?' · '+x.n:''),x])).keys()];
  const hkp=hk.length?'<p class="px-mute" style="margin:0">Hausse automatique : <b>'+hk.map(x=>esc(x.replace(/^\+(\d+)/,'+$1 %'))).join(' ; ')+'</b>'+(nts.every(x=>x.k==='surge')?'':' <span>(sur une partie des nuits)</span>')+'. Un prix modifié à la main passe avant.</p>':'';
  const OC=occOf(u),occ=OC?(()=>{const t=ds.map(d=>+OC.d[d]||0),M=Math.max(...t);return '<p class="px-mute" style="margin:0">'+(one?'Places réservées':'Places réservées, jour le plus chargé')+' : <b>'+M+' / '+OC.cap+'</b></p>'})():'';
  const dem=cur0+occ+hkp+(nb&&!isAtt()?'<p class="px-warn">'+nb+(nb>1?' nuits sont déjà occupées':' nuit est déjà occupée')+' sur ces dates. Les réservations existantes ne changent pas.</p>':'');
  const inp='<label class="px-lab" for="px-price">'+(isS?'Prix de la saison':(isAtt()?'Nouveau prix '+perTxt(u):'Nouveau prix par nuit'))+'</label><div class="px-step"><button type="button" data-px="step" data-n="-50" aria-label="Moins 50 dirhams">−</button><input id="px-price" inputmode="decimal" value="'+esc(price)+'" placeholder="0"><span>MAD</span><button type="button" data-px="step" data-n="50" aria-label="Plus 50 dirhams">+</button></div>'+
    '<div class="px-chips">'+[-20,-10,10,20,30].map(p=>'<button type="button" data-px="pct" data-n="'+p+'">'+(p>0?'+':'')+p+' %</button>').join('')+'</div>'+
    '<p class="px-mute" id="px-tot"></p>';
  let body;
  if(isS){
    body=inp+'<label class="px-lab" for="px-sn">Nom de la saison</label><input class="px-in" id="px-sn" value="'+esc(P.sn)+'" placeholder="Ex. Haute saison, Noël, Ramadan" maxlength="40">'+
      '<label class="px-chk"><input type="checkbox" id="px-yr"'+(P.yr?' checked':'')+'><span>Chaque année à ces dates</span></label>'+targetsHtml()+
      '<div class="px-acts"><button type="button" class="sv-btn" data-px="season-save"'+(S.canEdit?'':' disabled')+'>'+(ed?'Enregistrer la saison':'Créer la saison')+'</button>'+(ed?'<button type="button" class="sv-btn ghost danger-t" data-px="season-del">Supprimer la saison</button>':'')+'<button type="button" class="sv-btn ghost" data-px="clear">Annuler</button></div>'+
      '<p class="px-mute">Pour changer les dates, cliquez deux autres jours dans le calendrier.</p>';
  }else{
    const hasOwn=nts.some(x=>x.k==='day');
    body=dem+inp+(N>1?'<label class="px-chk"><input type="checkbox" id="px-we"'+(P.weekend?' checked':'')+'><span>'+(isAtt()?'Seulement les vendredis et samedis':'Seulement les nuits de vendredi et samedi')+'</span></label>':'')+targetsHtml()+
      '<div class="px-acts"><button type="button" class="sv-btn" data-px="apply"'+(S.canEdit?'':' disabled')+'>Appliquer ce prix</button>'+(hasOwn?'<button type="button" class="sv-btn ghost" data-px="reset">Revenir au prix habituel</button>':'')+'</div>'+
      (isAtt()?'<div class="px-sep"></div>'+(ds.some(d=>closedOf(u)[d])?'<button type="button" class="sv-btn ghost" data-px="open"'+(S.canEdit?'':' disabled')+'>Rouvrir ces dates</button> ':'')+(ds.every(d=>closedOf(u)[d])?'':'<button type="button" class="sv-btn ghost" data-px="close"'+(S.canEdit?'':' disabled')+'>Fermer ces dates à la réservation</button>')+'<p class="px-mute">Un jour fermé ne peut plus être réservé sur le site. Les réservations existantes ne changent pas.</p>':'')+
      '<div class="px-sep"></div><button type="button" class="px-lk big" data-px="season-from">Enregistrer ces dates comme saison →</button>'+
      histBox(doc);
  }
  return head+body;
}
function view(){
  const L=units();
  if(!L.length)return '<div class="sv-head"><h2>Prix & saisons</h2></div><p class="sv-empty">Ajoutez d\'abord un logement.</p>';
  if(!P.key||!L.some(x=>x.key===P.key)){P.key=L[0].key}
  if(!P.m)P.m=today().slice(0,7);
  const u=cur(),doc=docOf(P.key),[y,m]=P.m.split('-').map(Number);
  const attO=L.filter(x=>x.att),opts=SV().acc.filter(r=>r.units.length).map(r=>'<optgroup label="'+esc(r.name)+'">'+r.units.map(x=>'<option value="'+esc(r.id+'--'+x.id)+'"'+((r.id+'--'+x.id)===P.key?' selected':'')+'>'+esc(x.n||'Appartement')+'</option>').join('')+'</optgroup>').join('')+[['Excursions',x=>x.x.t!=='att'],['Attractions',x=>x.x.t==='att']].map(([t,f])=>{const G=attO.filter(f);return G.length?'<optgroup label="'+t+'">'+G.map(x=>'<option value="'+esc(x.key)+'"'+(x.key===P.key?' selected':'')+'>'+esc(x.r.name+(x.x.g>0?' · '+x.u.n:''))+'</option>').join('')+'</optgroup>':''}).join('');
  const legend='<div class="px-leg"><span><i class="l-season"></i>Saison</span><span><i class="l-own"></i>Prix modifié</span>'+(u.att?'<span><i class="l-shut"></i>Fermé</span>':'')+(u.att?'':'<span><i class="l-hike"></i>Hausse automatique</span>')+(u.att?'':'<span><i class="l-busy"></i>Occupé</span>')+'<span class="px-u">'+(u.att?'Prix '+perTxt(u)+', en MAD':'Prix par nuit, en MAD')+'</span></div>';
  return '<div class="px"><div class="px-main">'+
    '<div class="sv-head"><h2>Prix & saisons</h2></div>'+
    '<div class="px-bar-t"><label class="px-sel"><span class="sr">Appartement, excursion ou attraction</span><select data-px="unit" aria-label="Appartement, excursion ou attraction">'+opts+'</select></label>'+
    '<div class="px-nav"><button type="button" data-px="prev" aria-label="Mois précédent">‹</button><b>'+MONTHS[m-1]+' '+y+'</b><button type="button" data-px="next" aria-label="Mois suivant">›</button><button type="button" class="px-today" data-px="today">Aujourd\'hui</button></div></div>'+
    '<div class="px-cal" id="px-cal">'+monthGrid(u,doc)+'</div>'+legend+
    '<p class="px-mute">Cliquez le premier jour, puis le dernier, pour changer le prix d\'une période.'+(u.att?' Sur le site, la fiche affiche « à partir de » le prix le plus bas à venir ; le prix exact du jour apparaît à la réservation.':'')+'</p></div>'+
    '<aside class="px-side'+(P.a?' open':'')+'" id="px-side" aria-live="polite">'+(P.a?selPanel(u,doc):overviewPanel(u,doc))+'</aside></div>';
}

/* ---------- behaviour ---------- */
function paint(keepFocus){
  const w=root.querySelector('.px');if(!w)return;
  const y=scrollY,sy=(root.querySelector('#px-side')||{}).scrollTop||0,wasOpen=w.querySelector('.px-side.open');
  w.outerHTML=view();scrollTo(0,y);const s=root.querySelector('#px-side');if(s)s.scrollTop=sy;
  tot();
}
function tot(){
  const e=root.querySelector('#px-tot'),i=root.querySelector('#px-price');if(!e||!i||!P.a)return;
  const s=sel(),N=range(s.a,s.b).length,p=num(i.value);
  e.textContent=isAtt()?(p?eur0(p)+' '+perTxt(cur())+', '+N+NN(N):''):p?(N+(N>1?' nuits':' nuit')+' × '+eur0(p)+' = '+eur0(nm(p*N))):'';
}
function hist(doc,t,a,b,from,to){doc.hist.unshift({at:new Date().toISOString().slice(0,16).replace('T',' '),by:(window.SVBOOT||{}).user||'',t,a,b,from,to});doc.hist=doc.hist.slice(0,60)}
async function put(key,doc){return S.save('px',key,{days:doc.days,seasons:doc.seasons,off:doc.off||{},hist:doc.hist})}
async function shut(close){
  const u=cur(),s=sel(),ds=range(s.a,s.b),key=offKey(u),doc=docOf(key);
  ds.forEach(d=>{close?doc.off[d]=1:delete doc.off[d]});
  hist(doc,(close?'Fermé : ':'Rouvert : ')+u.r.name+' · '+ds.length+(ds.length>1?' jours':' jour'),ds[0],ds[ds.length-1],null,null);
  const ok=await put(key,doc);
  toast(ok?(close?'Dates fermées. Le site est à jour.':'Dates rouvertes. Le site est à jour.'):'Échec de l\'enregistrement. Rechargez la page et réessayez.');
  P.a=P.b='';P.picking=false;paint()}
function targets(){return [P.key,...[...P.targets].filter(k=>k!==P.key)]}
async function apply(reset){
  const s=sel(),ds=range(s.a,s.b).filter(d=>{if(!P.weekend||reset)return true;const w=new Date(d+'T12:00:00').getDay();return w===5||w===6}),p=reset?0:num(root.querySelector('#px-price').value);
  if(!reset&&!(p>0)){toast('Indiquez un prix supérieur à 0.');return}
  if(!ds.length){toast('Aucune nuit ne correspond (vendredi ou samedi).');return}
  let ok=true;
  for(const key of targets()){
    const u=units().find(x=>x.key===key);if(!u)continue;const doc=docOf(key),before=ds.reduce((t,d)=>t+ntu(u,doc,d).p,0)/ds.length;
    ds.forEach(d=>{if(reset){delete doc.days[d];return}
      const un=clone(doc);delete un.days[d];if(nm(ntu(u,un,d).p)===nm(p))delete doc.days[d];else doc.days[d]=p});
    const t=reset?'Prix habituel rétabli · '+ds.length+NN(ds.length):(p+' MAD · '+ds.length+NN(ds.length)+(targets().length>1?' · '+(u.u.n||''):''));
    hist(doc,t,ds[0],ds[ds.length-1],nm(before),reset?nm(ntu(u,doc,ds[0]).p):p);
    ok=(await put(key,doc))&&ok;
  }
  toast(ok?(reset?'Prix habituel rétabli. Le site est à jour.':'Prix enregistré. Le site est à jour.'):'Échec de l\'enregistrement. Rechargez la page et réessayez.');
  P.a=P.b='';P.price='';P.weekend=false;P.targets=new Set();paint();
}
async function saveSeason(){
  const s=sel(),p=num(root.querySelector('#px-price').value),n=root.querySelector('#px-sn').value.trim(),yr=root.querySelector('#px-yr').checked;
  if(!(p>0)){toast('Indiquez le prix de la saison.');return}
  if(!n){toast('Donnez un nom à la saison.');return}
  let ok=true;
  for(const key of targets()){
    const u=units().find(x=>x.key===key);if(!u)continue;const doc=docOf(key);
    const id=P.season!=='new'&&key===P.key?P.season:Math.random().toString(36).slice(2,8);
    const ex=doc.seasons.findIndex(x=>x.id===id),it={id,n,a:s.a,b:s.b,p,yr};
    if(ex>=0)doc.seasons.splice(ex,1);doc.seasons.push(it);          // la plus récente passe devant
    hist(doc,(ex>=0?'Saison modifiée : ':'Saison créée : ')+n,s.a,s.b,null,p);
    ok=(await put(key,doc))&&ok;
  }
  toast(ok?'Saison enregistrée. Le site est à jour.':'Échec de l\'enregistrement. Rechargez la page et réessayez.');
  P.a=P.b='';P.season=null;P.price='';P.targets=new Set();paint();
}
function pick(d){
  if(P.picking){P.b=d;P.picking=false}else{P.a=d;P.b='';P.picking=true}
  if(!P.season)P.price='';
}
root.addEventListener('click',async e=>{
  const t=e.target.closest('[data-px]');if(!t||!root.querySelector('.px'))return;
  const a=t.dataset.px;
  if(a==='day'){pick(t.dataset.d);paint();const sd=root.querySelector('#px-side');if(innerWidth<1000&&sd)sd.scrollIntoView({behavior:'smooth',block:'nearest'})}
  else if(a==='prev'||a==='next'){const [y,m]=P.m.split('-').map(Number),d=new Date(y,m-1+(a==='next'?1:-1),1);P.m=d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0');paint()}
  else if(a==='today'){P.m=today().slice(0,7);paint()}
  else if(a==='clear'){P.a=P.b='';P.picking=false;P.season=null;P.price='';P.targets=new Set();paint()}
  else if(a==='step'||a==='pct'){const i=root.querySelector('#px-price'),c=num(i.value)||(()=>{const u=cur(),s=sel(),doc=docOf(P.key);return s?ntu(u,doc,s.a).p:0})();
    const v=a==='step'?c+ +t.dataset.n:Math.round(c*(1+ +t.dataset.n/100));i.value=String(Math.max(0,nm(v)));P.price=i.value;tot()}
  else if(a==='apply')apply(false);
  else if(a==='close')shut(true);
  else if(a==='open')shut(false);
  else if(a==='reset')apply(true);
  else if(a==='season-from'){P.season='new';P.sn='';P.yr=false;P.price=root.querySelector('#px-price').value;paint()}
  else if(a==='season-new'){P.season='new';P.sn='';P.yr=false;P.price='';const s=today();P.a=s;P.b=PX.addD(s,6);P.picking=false;paint()}
  else if(a==='season-edit'){const doc=docOf(P.key),s=doc.seasons.find(x=>x.id===t.dataset.id);if(!s)return;P.season=s.id;P.sn=s.n;P.yr=!!s.yr;P.price=String(s.p);P.a=s.a;P.b=s.b;P.picking=false;P.m=s.a.slice(0,7);paint()}
  else if(a==='season-save')saveSeason();
  else if(a==='sg-new'){P.sg='new';paint()}
  else if(a==='sg-edit'){P.sg=t.dataset.id;paint()}
  else if(a==='sg-x'){P.sg=null;paint()}
  else if(a==='sg-save'||a==='sg-del'){
    const L=sgRules().map(x=>({...x}));let ok;
    if(a==='sg-del')L.splice(L.findIndex(x=>x.id===P.sg),1);
    else{
      const r={id:P.sg==='new'?'h'+Math.random().toString(36).slice(2,8):P.sg,n:root.querySelector('#px-gn').value.trim(),a:root.querySelector('#px-ga').value,b:root.querySelector('#px-gb').value,pct:Math.round(num(root.querySelector('#px-gp').value)),yr:root.querySelector('#px-gy').checked,est:root.querySelector('#px-ge').checked,k:'ferie',from:''};
      if(!r.n){toast('Indiquez le motif de la hausse.');return}
      if(!r.a||!r.b||(!r.yr&&r.b<r.a)){toast('Vérifiez les dates.');return}
      if(!(r.pct>=1&&r.pct<=300)){toast('Indiquez un pourcentage entre 1 et 300.');return}
      const i=L.findIndex(x=>x.id===r.id);if(i>=0){r.k=L[i].k||'ferie';r.from=L[i].from||''}
      i>=0?L[i]=r:L.push(r);
    }
    ok=await S.save('sg','main',{rules:L});toast(ok?(a==='sg-del'?'Hausse supprimée. Le site est à jour.':'Hausse enregistrée. Le site est à jour.'):'Échec de l\'enregistrement. Rechargez la page et réessayez.');
    if(ok)P.sg=null;paint()}
  else if(a==='season-del'){
    const d=root.querySelector('.sv-dlg');
    const yes=await new Promise(res=>{d.innerHTML='<div class="sv-dlg-box" role="alertdialog" aria-modal="true"><p>Supprimer cette saison ? Les nuits reviennent au prix de base (ou à leur prix du jour).</p><div class="sv-row"><button class="sv-btn ghost" data-no>Annuler</button><button class="sv-btn danger" data-yes>Supprimer</button></div></div>';d.hidden=false;
      d.onclick=ev=>{if(ev.target.closest('[data-yes]')){d.hidden=true;res(true)}else if(ev.target.closest('[data-no]')||ev.target===d){d.hidden=true;res(false)}}});
    if(!yes)return;
    const doc=docOf(P.key),s=doc.seasons.find(x=>x.id===P.season);doc.seasons=doc.seasons.filter(x=>x.id!==P.season);hist(doc,'Saison supprimée : '+(s?s.n:''),s?s.a:'',s?s.b:'',s?s.p:null,null);
    const ok=await put(P.key,doc);toast(ok?'Saison supprimée.':'Échec de l\'enregistrement.');P.a=P.b='';P.season=null;paint()}
  else if(a==='base-save'){
    const v=num(root.querySelector('#px-base').value);if(!(v>0)){toast('Indiquez un prix de base.');return}
    if(isAtt()){const u=cur(),x=u.x,d=clone(x);delete d.id;delete d.from;if(u.mode==='grp')d.g=v;else d.p=v;const doc=docOf(P.key);hist(doc,'Prix par défaut',null,null,u.u.p||null,v);const ok=await S.save('exc',x.id,d)&&await put(P.key,doc);P.base='';toast(ok?'Prix par défaut enregistré. Le site est à jour.':'Échec de l\'enregistrement.');paint();return}
    const u=cur(),r=SV().acc.find(x=>x.id===u.r.id),d=clone(r);delete d.id;delete d.from;d.units.forEach(x=>{if(x.id===u.u.id)x.p=v});
    const doc=docOf(P.key);hist(doc,'Prix de base',null,null,+u.u.p||null,v);
    const ok=await S.save('acc',r.id,d)&&await put(P.key,doc);P.base='';toast(ok?'Prix de base enregistré. Le site est à jour.':'Échec de l\'enregistrement.');paint()}
});
root.addEventListener('change',e=>{
  const t=e.target;if(!root.querySelector('.px'))return;
  if(t.dataset&&t.dataset.px==='unit'){P.key=t.value;P.a=P.b='';P.season=null;P.price='';P.base='';P.targets=new Set();paint()}
  else if(t.dataset&&t.dataset.px==='tg'){t.checked?P.targets.add(t.value):P.targets.delete(t.value)}
  else if(t.id==='px-we')P.weekend=t.checked;
  else if(t.id==='px-yr')P.yr=t.checked;
});
root.addEventListener('input',e=>{
  const t=e.target;if(!root.querySelector('.px'))return;
  if(t.id==='px-price'){P.price=t.value;tot()}else if(t.id==='px-sn')P.sn=t.value;else if(t.id==='px-base')P.base=t.value;
});
addEventListener('keydown',e=>{if(e.key==='Escape'&&P.a&&root.querySelector('.px')){P.a=P.b='';P.picking=false;P.season=null;paint()}});
window.PXV={view,after:tot,ready:()=>!!root.querySelector('.px')};
})();
