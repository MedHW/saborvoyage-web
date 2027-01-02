/* Administration: add, edit and delete residences, excursions and transfers, their photos,
   texts and prices, plus the iCal calendars of each flat. */
(function(){
const S=window.Store,{esc,money,img,iso,frd}=K;
const SV=()=>window.SV;
const root=document.getElementById('adm');
const clone=o=>JSON.parse(JSON.stringify(o));
const A={open:true,in:true,tab:'acc',ed:null,busy:0,err:'',cal:{acc:'',unit:'',m:''}};
const RCP=((window.SVBOOT||{}).role)==='reception';
const GST=((window.SVBOOT||{}).role)==='gestion';const PXR=(window.SVBOOT||{}).pxr||[];   // Coordination : logements, excursions, calendriers, prix ; jamais supprimer
const META={
  acc:{tab:'Logements',add:'Ajouter une résidence',neu:'Nouvelle résidence',del:'Mettre cette résidence et tous ses appartements à la corbeille ? Elle disparaît du site tout de suite, mais vous pourrez la restaurer depuis « Corbeille ».'},
  exc:{tab:'Excursions et attractions',add:'Ajouter une excursion ou une attraction',neu:'Nouvelle excursion',del:'Mettre cette excursion à la corbeille ? Elle disparaît du site tout de suite, mais vous pourrez la restaurer depuis « Corbeille ».'},
  fleet:{tab:'Transferts : véhicules et tarifs',add:'Ajouter un véhicule',neu:'Nouveau véhicule',del:'Mettre ce véhicule à la corbeille ? Il disparaît du site tout de suite, mais vous pourrez le restaurer depuis « Corbeille ».'},
  crew:{tab:'Page Équipe',add:'Ajouter une personne',neu:'Nouvelle personne',del:'Mettre cette fiche à la corbeille ? Elle disparaît du site tout de suite, mais vous pourrez la restaurer depuis « Corbeille ».'}
};
/* page Équipe du site : mêmes codes que CREW_LANGS et CREW_LEVELS (lib.php) */
const CWL=[['fr','Français'],['en','Anglais'],['ar','Arabe'],['es','Espagnol'],['de','Allemand'],['it','Italien'],['pt','Portugais'],['nl','Néerlandais'],['ru','Russe'],['zh','Chinois'],['ja','Japonais'],['ko','Coréen']],CWF={en:'gb',ar:'sa',zh:'cn',ja:'jp',ko:'kr'};
const CWV=[['diamant','Diamant'],['or','Or'],['argent','Argent'],['bronze','Bronze'],['','Sans niveau']];
const SRC={airbnb:'Airbnb',booking:'Booking.com',autre:'Autre plateforme',manuel:'Bloqué à la main',site:'Réservé sur le site'};
const canStore=()=>S.live&&S.canEdit;

/* ---------- small pieces ---------- */
function toast(t){const e=root.querySelector('.sv-toast');if(!e)return;e.textContent=t;e.hidden=false;clearTimeout(toast.t);toast.t=setTimeout(()=>e.hidden=true,3800)}
function saved(ok){toast(ok?'Enregistré. Le site est à jour.':'Échec de l\'enregistrement. Rechargez la page et réessayez.')}
function ask(text,yes){
  return new Promise(res=>{
    const d=root.querySelector('.sv-dlg');
    d.innerHTML='<div class="sv-dlg-box" role="alertdialog" aria-modal="true"><p></p><div class="sv-row"><button class="sv-btn ghost" data-no>Annuler</button><button class="sv-btn danger" data-yes></button></div></div>';
    d.querySelector('p').textContent=text;d.querySelector('[data-yes]').textContent=yes||'Supprimer';d.hidden=false;
    d.onclick=e=>{if(e.target.closest('[data-yes]')){d.hidden=true;res(true)}else if(e.target.closest('[data-no]')||e.target===d){d.hidden=true;res(false)}};
    d.querySelector('[data-no]').focus();
  });
}
function slug(s){return String(s).normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'').slice(0,40)||'item'}
function freeId(kind,name){const ids=new Set(SV()[kind].map(x=>x.id));let b=slug(name),id=b,n=2;while(ids.has(id))id=b+'-'+n++;return id}
function setP(o,path,v){const k=path.split('.');let x=o;for(let i=0;i<k.length-1;i++)x=x[k[i]]??(x[k[i]]={});x[k[k.length-1]]=v}
/* horaires : liste [[id, texte]] tant qu'on n'y touche pas, texte (un par ligne) dès qu'on écrit dans le champ */
function slotTxt(v){return Array.isArray(v)?v.map(x=>x[1]).join('\n'):String(v||'')}
/* compteur de caractères à droite du nom du champ */
function cnt(path,val,max){const n=String(val??'').trim().length;return '<em class="sv-cnt'+(n>max?' over':'')+'" data-cnt="'+path+'" data-max="'+max+'">'+n+' / '+max+'</em>'}
function fld(label,path,val,o){o=o||{};
  const a='data-b="'+path+'"'+(o.num?' data-num="1" inputmode="decimal"':'')+(o.type?' type="'+o.type+'"':'')+(o.ph?' placeholder="'+esc(o.ph)+'"':'');
  return '<label class="sv-f'+(o.cls?' '+o.cls:'')+'"><span>'+label+(o.max?cnt(path,val,o.max):'')+'</span>'+(o.area?'<textarea rows="'+o.area+'" '+a+'>'+esc(val??'')+'</textarea>':'<input '+a+' value="'+esc(val??'')+'">')+(o.hint?'<small>'+o.hint+'</small>':'')+'</label>';
}
/* Non/Oui = interrupteur ; 2 ou 3 options = cartes à toucher ; au-delà = liste. Champs natifs : clavier et lecteurs d'écran compris. */
const promoSw=(e,d)=>{const off=d.nocode===undefined?(e.kind==='exc'&&d.t==='att'):!!d.nocode;
  return '<section class="sv-sec"><label class="ch-sw"><span><b>Promotions</b><small>'+(off?'Désactivées : ni code promo ni promotion fixe sur cette fiche.':'Activées : codes promo et promotion fixe possibles.')+'</small></span><input type="checkbox" role="switch" data-act="promos-sw"'+(off?'':' checked')+'></label><p class="sv-hint">Effet immédiat sur le site, sans « Enregistrer ».</p></section>'};
function sel(label,path,val,opts){
  const v=String(val??''),[o0,o1]=opts;
  if(opts.length===2&&/^Non\b/.test(o0[1])&&/^Oui\b/.test(o1[1])){
    const h=o1[1].split(' : ')[1]||'';
    return '<label class="ch-sw"><span><b>'+label+'</b>'+(h?'<small>'+esc(h[0].toUpperCase()+h.slice(1))+'</small>':'')+'</span><input type="checkbox" role="switch" data-b="'+path+'" data-on="'+o1[0]+'" data-off="'+o0[0]+'"'+(v===o1[0]?' checked':'')+'></label>'}
  if(opts.length<4)return '<fieldset class="ch"><legend>'+label+'</legend><div class="ch-o">'+opts.map(o=>{const [t,h]=o[1].split(' : ');
    return '<label><input type="radio" name="ch-'+path+'" data-b="'+path+'" value="'+o[0]+'"'+(v===o[0]?' checked':'')+'><span><b>'+esc(t)+'</b>'+(h?'<small>'+esc(h[0].toUpperCase()+h.slice(1))+'</small>':'')+'</span></label>'}).join('')+'</div></fieldset>';
  return '<label class="sv-f"><span>'+label+'</span><select data-b="'+path+'">'+opts.map(o=>'<option value="'+o[0]+'"'+(v===o[0]?' selected':'')+'>'+esc(o[1])+'</option>').join('')+'</select></label>'}
function grid(arr,o){o=o||{};const L=A.ed.lists.push(arr)-1;
  return '<div class="sv-ph">'+arr.map((p,i)=>'<figure'+(o.cover&&A.ed.d.cover===p?' class="cov"':'')+'><img src="'+img(p)+'" alt="Photo '+(i+1)+'" loading="lazy">'+
    (o.cover&&A.ed.d.cover===p?'<em>Couverture</em>':!o.cover&&i===0&&o.first?'<em>'+o.first+'</em>':'')+
    '<figcaption><button type="button" data-pa="left" data-l="'+L+'" data-i="'+i+'" aria-label="Déplacer avant"'+(i?'':' disabled')+'>←</button><button type="button" data-pa="right" data-l="'+L+'" data-i="'+i+'" aria-label="Déplacer après"'+(i<arr.length-1?'':' disabled')+'>→</button>'+
    (o.cover?'<button type="button" data-pa="cover" data-l="'+L+'" data-i="'+i+'" aria-label="Choisir comme photo de couverture">★</button>':'')+
    '<button type="button" class="x" data-pa="del" data-l="'+L+'" data-i="'+i+'" aria-label="Supprimer la photo">✕</button></figcaption></figure>').join('')+
    '<label class="sv-add"><input type="file" accept="image/*" multiple data-up="'+L+'"><b>+</b>Ajouter des photos</label></div>';
}
function one(path,ref){return '<div class="sv-one">'+(ref?'<img src="'+img(ref)+'" alt="Photo actuelle">':'<div class="sv-none">Pas encore de photo</div>')+'<label class="sv-btn ghost"><input type="file" accept="image/*" data-up1="'+path+'">'+(ref?'Remplacer la photo':'Choisir une photo')+'</label></div>'}

/* ---------- position Google Maps d'une résidence ---------- */
const GPIN='<svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21.500s-7-6.100-7-11.500a7 7 0 0 1 14 0c0 5.400-7 11.500-7 11.500z"/><circle cx="12" cy="10" r="2.600"/></svg>';
const inMA=(a,o)=>isFinite(a)&&isFinite(o)&&a>20&&a<36.500&&o>-18&&o<-0.500;
const mapsUrl=g=>'https://www.google.com/maps/search/?api=1&query='+g.lat+','+g.lng;
function geoParse(t){
  t=String(t||'').trim();
  let m=t.match(/^\(?\s*(-?\d{1,2}\.\d+)\s*[,;]?\s+(-?\d{1,3}\.\d+)\s*\)?$/)||t.match(/^\(?\s*(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)\s*\)?$/);
  if(m)return {lat:+m[1],lng:+m[2]};
  let u=t;try{u=decodeURIComponent(t)}catch(e){}
  m=u.match(/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/)||u.match(/@(-?\d+\.\d+),(-?\d+\.\d+)/)||u.match(/[?&](?:q|query|ll|destination|center)=(-?\d+\.\d+)[, +](-?\d+\.\d+)/);
  return m?{lat:+m[1],lng:+m[2]}:null}
function pinCard(d,ui){
  const u=ui!=null,o=u?d.units[ui]:d,fb=u?d.geo:null;
  const ok=x=>x&&isFinite(x.lat)&&isFinite(x.lng)&&(+x.lat||+x.lng)?x:null,g=ok(o.geo),k=u?String(ui):'R';
  const who=u?'de cet appartement':'de la résidence';
  return '<div class="sv-gpin'+(u?' un':'')+(g?' ok':'')+'"><span class="sv-gpin-i">'+GPIN+'</span><div class="sv-gpin-b"><b>'+(u?'Position précise (facultatif)':'Position sur Google Maps')+'</b>'+
   '<div class="sv-gpin-r"><input data-geo="'+k+'" type="text" inputmode="url" autocomplete="off" placeholder="Collez le lien Google Maps '+who+'" value="'+esc(g&&o.geo.url||'')+'" aria-label="Lien Google Maps"><button type="button" class="sv-btn" data-act="geo-go" data-gu="'+k+'">'+(g?'Remplacer':'Placer le repère')+'</button></div>'+
   '<small>'+(g?'Repère enregistré : '+(+g.lat).toFixed(5)+', '+(+g.lng).toFixed(5)+' · <a href="'+esc(mapsUrl(g))+'" target="_blank" rel="noopener">Voir sur Google Maps</a> · <button type="button" class="sv-txt x" data-act="geo-del" data-gu="'+k+'">Retirer</button>':
    u?(ok(fb)?'Sans lien ici, le site utilise la position de la résidence. Utile quand chaque appartement a son numéro ou son entrée.':'Dans Google Maps : Partager, puis Copier le lien.'):'Dans Google Maps : Partager, puis Copier le lien. Le repère apparaît sur la carte du site et le lien part dans l\'e-mail de confirmation.')+'</small></div></div>'}

/* ---------- views ---------- */
function login(){
  return '<div class="sv-login"><form class="sv-card" id="sv-login"><img src="img/logo-v2.png" alt="Sabor Voyage" width="170" height="88"><h1>Espace administrateur</h1>'+
   '<label class="sv-f"><span>Utilisateur</span><input id="sv-u" autocomplete="username" autocapitalize="none"></label>'+
   '<label class="sv-f"><span>Mot de passe</span><input id="sv-p" type="password" autocomplete="current-password"></label>'+
   (A.err?'<p class="sv-err">'+A.err+'</p>':'')+'<button class="sv-btn">Entrer</button><a class="sv-back" href="#">Retour au site</a></form></div>';
}
function banner(){
  if(S.state==='wait')return '<p class="sv-ban">Connexion aux données du site…</p>';
  if(canStore())return '';
  return '<p class="sv-ban warn">Lecture seule : votre rôle ne permet pas de modifier le contenu.</p>';
}
function list(kind){
  if(kind==='fleet')return trView()+places();
  if(kind==='crew')return crewList();
  const L=SV()[kind],m=META[kind],acc=kind==='acc',pl=(n,w)=>n+' '+w+(n>1?'s':'');
  const row=(x,i)=>{
    const th=acc?x.cover:x.ph[0],t=acc?x.name:x.n,nph=acc?x.units.reduce((n,u)=>n+u.ph.length,0):x.ph.length;
    const tags=acc?[]:[x.t==='att'?'Attraction':'',x.special?'<em>Spéciale</em>':'',x.promo&&x.promo.on?'<em>−'+(+x.promo.pct||0)+' %</em>':''].filter(Boolean);
    const fxd=!acc&&x.pe!=null&&x.pe!=='';
    const sub=acc?[esc(x.loc||''),pl(x.units.length,'appartement')]:[esc(x.d||''),x.g>0?'privée ou en groupe':''];
    const price=acc?x.from:+x.p||0;
    return '<li class="tr-it tr-fl it" data-row="'+esc(x.id)+'"><button type="button" class="tr-fm" data-act="edit" data-id="'+esc(x.id)+'">'+
      (th?'<img class="it-ph" src="'+img(th)+'" alt="" loading="lazy">':'<span class="it-ph no">'+tsvg('photo')+'</span>')+
      '<span class="tr-w"><b>'+esc(t)+'</b><small>'+sub.filter(Boolean).join(' · ')+(nph?'':' · <em class="no">sans photo</em>')+'</small>'+(tags.length?'<span class="it-tg">'+tags.map(t=>t[0]==='<'?t:'<i>'+t+'</i>').join('')+'</span>':'')+'</span>'+
      '<span class="it-p">'+(price?'<small>'+(acc?'dès':x.g>0?'privée':'')+'</small><b>'+money(price)+'</b><small>'+(acc?'la nuit':fxd?'prix fixe':'par personne')+'</small>':'<small>Prix à fixer</small>')+'</span></button>'+
     '<span class="tr-ord"><button type="button" data-act="up" data-id="'+esc(x.id)+'" aria-label="Monter '+esc(t)+'"'+(i?'':' disabled')+'>'+tsvg('up')+'</button><button type="button" data-act="down" data-id="'+esc(x.id)+'" aria-label="Descendre '+esc(t)+'"'+(i<L.length-1?'':' disabled')+'>'+tsvg('down')+'</button></span></li>';
  };
  return '<div class="sv-head"><div><h2>'+m.tab+'</h2><p>Touchez une ligne pour la modifier. L\'ordre est celui du site.</p></div><button type="button" class="sv-btn" data-act="new">'+tsvg('plus')+(acc?'Ajouter une résidence':'Ajouter')+'</button></div>'+
   (L.length?'<ul class="tr-gc it-l">'+L.map(row).join('')+'</ul>':'<div class="sv-empty"><b>Rien ici pour le moment</b><span>Ajoutez la première fiche avec le bouton ci-dessus.</span></div>');
}
const crewName=x=>[x.fn,x.ln].filter(Boolean).join(' ');
function crewList(){
  const L=SV().crew;
  const row=(x,i)=>{const t=crewName(x),lv=x.lv&&(CWV.find(v=>v[0]===x.lv)||[])[1];
    return '<li class="tr-it tr-fl it" data-row="'+esc(x.id)+'"><button type="button" class="tr-fm" data-act="edit" data-id="'+esc(x.id)+'">'+
      (x.ph?'<img class="it-ph" src="'+img(x.ph)+'" alt="" loading="lazy" style="object-position:50% 20%">':'<span class="it-ph no">'+tsvg('photo')+'</span>')+
      '<span class="tr-w"><b class="notranslate">'+esc(t)+'</b><small>'+[lv?'<span>'+lv+'</span>':'',x.ph?'':'<em class="no">sans photo</em>'].filter(Boolean).join(' · ')+'</small>'+(x.off?'<span class="it-tg"><i>Masqué sur le site</i></span>':'')+'</span></button>'+
     '<span class="tr-ord"><button type="button" data-act="up" data-id="'+esc(x.id)+'" aria-label="Monter '+esc(t)+'"'+(i?'':' disabled')+'>'+tsvg('up')+'</button><button type="button" data-act="down" data-id="'+esc(x.id)+'" aria-label="Descendre '+esc(t)+'"'+(i<L.length-1?'':' disabled')+'>'+tsvg('down')+'</button></span></li>'};
  return '<div class="sv-head"><div><h2>Page Équipe</h2><p>Touchez une ligne pour la modifier. L\'ordre est celui du site.</p></div><button type="button" class="sv-btn" data-act="new">'+tsvg('plus')+'Ajouter une personne</button></div>'+
   (L.length?'<ul class="tr-gc it-l">'+L.map(row).join('')+'</ul>':'<div class="sv-empty"><b>Personne pour le moment</b><span>Le lien « Équipe » apparaît dans le menu du site dès la première fiche affichée.</span></div>');
}
const SPECIAL0=[{from:{t:'city',v:'Taghazout'},to:{t:'place',v:'aga'},price:300,both:true,on:true}];
const PAIRS0=[{a:'Marrakech',b:'Casablanca',km:230},{a:'Marrakech',b:'Fès',km:550}];
const cnorm=x=>String(x||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim();
/* une ligne par ville connue du site, avec ce qui est déjà réglé (anciens « rates » repris) ; vide = valeurs par défaut */
function citiesTable(c){
  const src=Array.isArray(c.cities)?c.cities:Array.isArray(c.rates)?c.rates:[{city:'Marrakech',rate:7.7,lead_out:60,lead_city:30}],used=new Set();
  const row=(city,lat,lng)=>{const r=src.find(x=>cnorm(x.city)===cnorm(city))||{};used.add(cnorm(city));return {city,lat,lng,rate:r.rate??'',short:r.short??'',lead_city:r.lead_city??'',lead_out:r.lead_out??''}};
  const L=Loc.cities().map(x=>row(x.city,x.lat,x.lng)).sort((a,b)=>(cnorm(a.city)==='marrakech'?-1:cnorm(b.city)==='marrakech'?1:a.city.localeCompare(b.city)));
  src.forEach(x=>{if(x.city&&!used.has(cnorm(x.city)))L.push({city:x.city,lat:null,lng:null,rate:x.rate??'',short:x.short??'',lead_city:x.lead_city??'',lead_out:x.lead_out??''})});
  return L;
}
function tconf(){const c=(SV().tarif||[]).find(x=>x.id==='conf')||{};return {lead_air:30,lead_city:30,lead_out:60,out_km:10,rate:7.7,short_on:'on',short_km:5,short_price:50,...c,cities:citiesTable(c),pairs:Array.isArray(c.pairs)?c.pairs:PAIRS0.map(p=>({...p})),special:Array.isArray(c.special)?c.special:SPECIAL0.map(r=>({...r}))}}
/* trajets spéciaux : une extrémité = une ville entière (« c:Taghazout ») ou un lieu précis du catalogue (« p:aga ») */
const spKey=e=>e&&e.v?(e.t==='gid'?'g:':e.t==='place'?'p:':'c:')+e.v:'';
function spOpts(cur){
  const P=Loc.list(),by={};P.forEach(l=>{(by[l.city]=by[l.city]||[]).push(l)});
  const cities=Loc.cities().map(x=>x.city).sort((a,b)=>a.localeCompare(b));
  const o=(v,t)=>'<option value="'+esc(v)+'"'+(v===cur?' selected':'')+'>'+esc(t)+'</option>';
  return '<option value=""'+(cur?'':' selected')+'>Choisir…</option><optgroup label="Toute la ville">'+cities.map(c=>o('c:'+c,c+' (toute la ville)')).join('')+'</optgroup>'+
   '<optgroup label="Un lieu précis seulement">'+Object.keys(by).sort((a,b)=>a.localeCompare(b)).flatMap(c=>by[c].filter(l=>l.type!=='autre').map(l=>o('p:'+l.id,l.name+' · '+c))).join('')+'</optgroup>';
}
const gname=v=>{for(const r of (rawConf().special||[]))for(const e of [r.from,r.to])if(e&&e.t==='gid'&&e.v===v&&e.n)return e.n;return 'Lieu Google'};
const spName=e=>e?(e.t==='gid'?(e.n||'Lieu Google'):e.t==='place'?((Loc.list().find(l=>l.id===e.v)||{}).name||e.v):e.v):'';
/* Trajets spéciaux : une carte par trajet ; on en ouvre une pour la modifier (A.spOpen). Chaque extrémité : « Toute la ville » ou « Un lieu précis », avec recherche. */
const nz=x=>String(x||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
const spTxt=k=>{const m=/^([cpg]):(.+)$/.exec(k||'');return m?(m[1]==='g'?gname(m[2]):m[1]==='p'?spName({t:'place',v:m[2]}):m[2]):''};
let spT=0;
/* recherche Google (les mêmes lieux que le client choisit sur le site) pour « Un lieu précis » */
function spGoogle(k){
  const i=+k.slice(0,-1),w=k.slice(-1),r=A.ed&&A.ed.d.special[i];if(!r)return;
  const cur=r[w+'k']||'',ty=r[w+'t']||(/^[pg]:/.test(cur)?'p':'c'),q=((A.spQ||{})[k]||'').trim();
  clearTimeout(spT);if(ty!=='p'||q.length<3)return;
  spT=setTimeout(async()=>{
    let d=null;try{d=await S.api('GET','/api/lieux?'+new URLSearchParams({q,s:(A.sps=A.sps||Math.random().toString(36).slice(2)+Date.now().toString(36)),l:'fr'}))}catch(e){}
    if(!A.ed||((A.spQ||{})[k]||'').trim()!==q)return;
    (A.spG=A.spG||{})[k]=((d&&d.r)||[]).map(p=>({id:String(p.id).replace(/^g:/,''),name:p.name,sub:p.sub||p.city||''})).slice(0,6);
    const u=root.querySelector('#spr-'+k);if(u)u.innerHTML=spRes(i,w);
  },280);
}
function spRes(i,w){
  const r=A.ed.d.special[i],cur=r[w+'k']||'',ty=(r[w+'t']||(/^[pg]:/.test(cur)?'p':'c')),q=nz((A.spQ||{})[i+w]||'');
  const L=ty==='c'?Loc.cities().map(x=>x.city).sort((a,b)=>a.localeCompare(b)).filter(c=>!q||nz(c).includes(q)).map(c=>['c:'+c,c,'Tous les lieux de la ville'])
    :Loc.list().filter(l=>l.type!=='autre'&&(!q||nz(l.name+' '+l.city).includes(q))).sort((a,b)=>(a.type==='air'?0:1)-(b.type==='air'?0:1)||a.city.localeCompare(b.city)).map(l=>['p:'+l.id,l.name,l.city]);
  const G=ty==='p'&&q.length>=3?((A.spG||{})[i+w]||[]).map(g=>['g:'+g.id,g.name,g.sub||g.city||'','Google']):[];
  return G.concat(L).slice(0,q?10:5).map(x=>'<li><button type="button" class="rr'+(x[0]===cur?' on':'')+'" data-act="sp-pick" data-i="'+i+'" data-w="'+w+'" data-v="'+esc(x[0])+'" data-n="'+esc(x[3]?x[1]:'')+'"><span>'+esc(x[1])+'</span><small>'+esc(x[2])+'</small></button></li>').join('')||'<li class="sp-none">Aucun résultat</li>';
}
function spEnd(i,w,lab){
  const r=A.ed.d.special[i],cur=r[w+'k']||'',ty=(r[w+'t']||(/^[pg]:/.test(cur)?'p':'c'));
  return '<div class="sp-end rr"><div class="sp-el">'+lab+(cur&&(cur.startsWith(ty+':')||(ty==='p'&&cur.startsWith('g:')))?' · <b>'+esc(cur.startsWith('g:')&&r[w+'n']?r[w+'n']:spTxt(cur))+'</b>':'')+'</div><div class="sp-seg rr" role="group" aria-label="'+lab+'"><button type="button" class="rr'+(ty==='c'?' on':'')+'" data-act="sp-type" data-i="'+i+'" data-w="'+w+'" data-v="c">Toute la ville</button><button type="button" class="rr'+(ty==='p'?' on':'')+'" data-act="sp-type" data-i="'+i+'" data-w="'+w+'" data-v="p">Un lieu précis</button></div>'+
   '<input class="sp-q rr" data-spq="'+i+w+'" type="search" autocomplete="off" placeholder="'+(ty==='c'?'Chercher une ville':'Chercher un hôtel, une adresse, un lieu (Google)')+'" value="'+esc((A.spQ||{})[i+w]||'')+'"><ul class="sp-res" id="spr-'+i+w+'">'+spRes(i,w)+'</ul></div>';
}
function specialSec(d){
  const op=A.spOpen;
  return '<section class="sv-sec sp-sec">'+(A.ed.only==='special'?'':'<div class="sv-sech"><h3>Trajets spéciaux</h3></div>')+'<p class="sv-hint">Un prix fixe, le même pour tous les véhicules, prioritaire sur les autres tarifs.</p>'+
   (d.special.length?'':'<p class="sp-empty">Aucun trajet spécial pour le moment.</p>')+
   d.special.map((r,i)=>{
     const on=String(r.on)!=='0'&&r.on!==false,both=String(r.both)!=='0'&&r.both!==false,kind=k=>!k?'À choisir':k.startsWith('p:')?'Lieu précis':'Toute la ville';
     const head='<div class="sp-top"><div class="sp-route"><span><small>'+kind(r.fk)+'</small><b>'+esc(spTxt(r.fk)||'Départ')+'</b></span><i aria-hidden="true">'+(both?'⇄':'→')+'</i><span><small>'+kind(r.tk)+'</small><b>'+esc(spTxt(r.tk)||'Arrivée')+'</b></span></div>'+
       '<div class="sp-meta"><span class="sp-p">'+(+r.price>0?money(+r.price):'Prix ?')+'</span><button type="button" class="sp-sw rr" role="switch" aria-checked="'+on+'" aria-label="Actif" data-act="sp-on" data-i="'+i+'"></button>'+(op===i?'':'<button type="button" class="sp-ed rr" data-act="sp-open" data-i="'+i+'">Modifier</button>')+'</div></div>';
     if(op!==i)return '<div class="sp-card rr'+(on?'':' off')+'">'+head+'</div>';
     return '<div class="sp-card rr open">'+head+'<div class="sp-body">'+spEnd(i,'f','Départ')+spEnd(i,'t','Arrivée')+
       '<div class="sp-el">Sens</div><div class="sp-dir"><button type="button" class="rr'+(both?' on':'')+'" data-act="sp-both" data-i="'+i+'" data-v="1">⇄ Aller et retour</button><button type="button" class="rr'+(both?'':' on')+'" data-act="sp-both" data-i="'+i+'" data-v="0">→ Aller seulement</button></div>'+
       '<label class="sv-f"><span>Prix, tous véhicules (MAD)</span><input data-b="special.'+i+'.price" data-num="1" inputmode="numeric" value="'+esc(r.price??'')+'" placeholder="300"></label>'+
       '<div class="sp-act"><button type="button" class="sv-txt x" data-act="sp-del" data-i="'+i+'">Supprimer ce trajet</button><button type="button" class="sv-btn" data-act="sp-close">Terminé</button></div></div></div>';
   }).join('')+
   '<button type="button" class="sp-add rr" data-act="sp-add">+ Ajouter un trajet spécial</button><p class="sv-hint">Pensez à « Enregistrer » en bas de la page.</p></section>';
}
function tarifs(){
  const c=tconf(),f=SV().fleet[0];
  const row=(id,t,s)=>{const x=(SV().tarif||[]).find(y=>y.id===id)||{bands:[]},B=(x.bands||[]).slice().sort((a,b)=>a.km-b.km);
    return '<li class="sv-item noimg"><div class="sv-it"><b>'+t+'</b><span>'+s+'</span><span>'+(B.length&&f?B.map(b=>'≤ '+b.km+' km : '+money(+((b.p||{})[f.id])||0)).join(' · ')+' ('+esc(f.n)+')':'Aucun tarif')+'</span></div><div class="sv-acts"><button class="w" data-act="tarif" data-id="'+id+'">Modifier les prix</button></div></li>'};
  return '<div class="sv-head" style="margin-top:28px"><h2>Tarifs</h2></div><p class="sv-hint">Prix fixe par tranche de kilomètres et par véhicule. Le client voit le prix final avant de réserver ; un aller-retour coûte deux trajets. Les trajets d\'une ville à une autre ne passent pas par ces tranches : ils ont leur tarif au km (ligne ci-dessous).</p><ul class="sv-list">'+
   '<li class="sv-item noimg"><div class="sv-it"><b>Trajets spéciaux</b><span>'+(c.special.filter(r=>r.on!==false).length?c.special.filter(r=>r.on!==false).map(r=>esc(spName(r.from)+(r.both===false?' → ':' ↔ ')+spName(r.to))+' : '+money(+r.price||0)).join(' · '):'Aucun')+'</span></div><div class="sv-acts"><button class="w" data-act="tarif" data-id="conf" data-only="special">Modifier les trajets</button></div></li>'+
   row('air','Tarifs aéroport','Trajets depuis ou vers un aéroport')+row('city','Tarifs ville','Trajets dans une ville ou entre deux villes')+
   '<li class="sv-item noimg"><div class="sv-it"><b>Villes : prix au km et délais</b><span>Entre deux villes : '+(+c.rate||7.7)+' MAD par km par défaut ; '+c.cities.filter(r=>r.rate!==''||r.lead_out!==''||r.lead_city!=='').length+' ville(s) avec des réglages propres</span><span>Court trajet en ville : '+(c.short_on==='off'?'désactivé':'moins de '+c.short_km+' km = '+c.short_price+' MAD')+'</span><span>Délai minimum par défaut : aéroport de Marrakech '+c.lead_air+' min · en ville '+c.lead_city+' min · hors de la ville '+c.lead_out+' min</span></div><div class="sv-acts"><button class="w" data-act="tarif" data-id="conf">Modifier</button></div></li></ul>';
}
/* même règle que vehicle_mult() côté serveur : moyenne des prix par tranche ÷ prix du premier véhicule, arrondie à 0,05 */
function vmultDef(v){const F=SV().fleet,ref=F[0]&&F[0].id;if(!ref||ref===v.id)return 1;let s=0,n=0;['air','city'].forEach(k=>(((SV().tarif||[]).find(x=>x.id===k)||{}).bands||[]).forEach(b=>{const a=+((b.p||{})[ref])||0,x=+((b.p||{})[v.id])||0;if(a>0&&x>0){s+=x/a;n++}}));return n?Math.round(s/n*20)/20:1}
function tarifEd(d){
  if(A.ed.id==='conf'){
    const mn=(l,k)=>fld(l,k,d[k],{num:1});
    const cell=(i,k,ph)=>'<input data-b="cities.'+i+'.'+k+'" data-num="1" inputmode="decimal" placeholder="'+ph+'" value="'+esc(d.cities[i][k]??'')+'" aria-label="'+esc(d.cities[i].city)+'">';
    if(A.ed.only==='special')return specialSec(d);
    return '<section class="sv-sec"><h3>Valeurs par défaut</h3><p class="sv-hint">Elles servent pour toute ville qui n\'a pas de réglage propre dans le tableau plus bas. Les délais sont en minutes, heure du Maroc ; 0 = aucun délai.</p><div class="sv-2">'+
     fld('Prix par km entre deux villes (MAD, tout compris)','rate',d.rate,{num:1,hint:'À 7,7 MAD, 230 km = 1 771 MAD. Aéroport↔ville et même ville gardent leurs tranches fixes (Tarifs aéroport, Tarifs ville).'})+
     fld('Aéroport de Marrakech (min)','lead_air',d.lead_air,{num:1})+fld('En ville (min)','lead_city',d.lead_city,{num:1})+fld('Hors de la ville (min)','lead_out',d.lead_out,{num:1})+fld('« Hors de la ville » à partir de (km)','out_km',d.out_km,{num:1})+'</div></section>'+
     '<section class="sv-sec"><h3>Prix au km par véhicule</h3><p class="sv-hint">Entre deux villes, le prix = km × prix au km × coefficient du véhicule. Le premier véhicule de la liste est la base (×1). Case vide = coefficient calculé d\'après vos tranches fixes (voir la valeur grisée). Exemple : 230 km à '+(+d.rate||7.7)+' MAD/km.</p><div class="sv-3">'+
      SV().fleet.map(v=>{const m=+String(d.mult&&d.mult[v.id]||'').replace(',','.')||vmultDef(v);return fld(esc(v.n)+' (coefficient)','mult.'+v.id,(d.mult||{})[v.id]||'',{num:1,ph:String(vmultDef(v)).replace('.',','),hint:'230 km = '+Math.round(230*(+d.rate||7.7)*m).toLocaleString('fr-FR')+' MAD'})}).join('')+'</div></section>'+
     '<section class="sv-sec"><h3>Court trajet en ville</h3><p class="sv-hint">Un trajet à l\'intérieur d\'une même ville, de moins de quelques kilomètres, a un prix fixe, le même pour tous les véhicules. Il passe avant les tranches de « Tarifs ville ». Ne concerne ni les aéroports ni les trajets d\'une ville à une autre. Chaque ville peut avoir son propre prix dans le tableau ci-dessous.</p><div class="sv-3"><label class="sv-f"><span>Prix fixe court trajet</span><select data-b="short_on"><option value="on"'+(d.short_on==='off'?'':' selected')+'>Activé</option><option value="off"'+(d.short_on==='off'?' selected':'')+'>Désactivé</option></select></label>'+fld('Prix fixe (MAD)','short_price',d.short_price,{num:1})+fld('Moins de (km)','short_km',d.short_km,{num:1})+'</div></section>'+
     '<section class="sv-sec"><h3>Villes</h3><p class="sv-hint">Chaque ville de départ a son tarif et son délai, car nos partenaires changent d\'une ville à l\'autre. Une case vide = la valeur par défaut. Pour un aller-retour, le retour utilise la ville de l\'autre extrémité. Touchez une ville sur la carte pour aller à sa ligne.</p>'+
     '<div class="sv-cm" id="sv-citymap" aria-label="Carte des villes"></div>'+
     '<div class="sv-ct" role="table"><div class="sv-cr h" role="row"><span>Ville de départ</span><span>MAD / km</span><span>Court trajet (MAD)</span><span>Délai en ville (min)</span><span>Délai hors ville (min)</span></div>'+
     d.cities.map((r,i)=>'<div class="sv-cr" role="row" data-city="'+i+'"><b>'+esc(r.city)+'</b>'+cell(i,'rate',esc(d.rate))+cell(i,'short',esc(d.short_price))+cell(i,'lead_city',esc(d.lead_city))+cell(i,'lead_out',esc(d.lead_out))+'</div>').join('')+'</div></section>'+
     '<section class="sv-sec"><h3>Distances fixées entre deux villes</h3><p class="sv-hint">La distance par la route est calculée automatiquement. Pour qu\'un trajet entre deux villes ait toujours la même distance (donc le même prix), ajoutez-le ici. Elle compte dans les deux sens.</p>'+
     d.pairs.map((p,i)=>'<div class="sv-sech"><div class="sv-3">'+fld('Ville A','pairs.'+i+'.a',p.a)+fld('Ville B','pairs.'+i+'.b',p.b)+fld('Distance (km)','pairs.'+i+'.km',p.km,{num:1})+'</div><button type="button" class="sv-txt x" data-act="pair-del" data-i="'+i+'">Retirer</button></div>').join('')+
     '<button type="button" class="sv-btn ghost" data-act="pair-add">+ Ajouter une distance</button></section>'+
     '<section class="sv-sec"><h3>Recherche d\'adresses</h3><label class="sv-f"><span>Hôtels, riads, villas et rues hors de la liste</span><select data-b="places"><option value=""'+(d.places==='google'?'':' selected')+'>OpenStreetMap (gratuit, sans clé)</option><option value="google"'+(d.places==='google'?' selected':'')+'>Google (plus complet, clé installée sur le serveur)</option></select><small>Google trouve bien plus de riads et de villas. Sans clé ou au-delà du plafond du jour, le site revient tout seul à OpenStreetMap.</small></label><a class="sv-btn ghost" href="https://saborvoyage.com/places.php?diag=1" target="_blank" rel="noopener" style="margin-top:10px">Tester la connexion Google</a><p class="sv-hint">Ouvre une page qui vérifie le fichier, la clé, l\'API et la facturation, et dit en clair ce qui manque.</p></section>'+
     '';
  }
  const F=SV().fleet;let h='<p class="sv-ban">'+(A.ed.id==='air'?'Transfert aéroport : trajets depuis ou vers un aéroport.':'Transfert ville : trajets dans une ville ou entre deux villes.')+' Laissez un prix vide pour ne pas proposer ce véhicule sur cette distance. Au-delà de la dernière tranche, le client contacte le responsable des transferts.</p>';
  d.bands.forEach((b,i)=>{
    h+='<section class="sv-sec"><div class="sv-sech"><h3>'+(i?'De '+(d.bands[i-1].km||'…')+' à '+(b.km||'…')+' km':'Jusqu\'à '+(b.km||'…')+' km')+'</h3><button type="button" class="sv-txt x" data-act="band-del" data-i="'+i+'">Supprimer la tranche</button></div>'+
      fld('Jusqu\'à (km)','bands.'+i+'.km',b.km||'',{num:1,cls:'sv-km'})+'<div class="sv-2">'+F.map(v=>fld(esc(v.n)+' (MAD)','bands.'+i+'.p.'+v.id,(b.p||{})[v.id]||'',{num:1})).join('')+'</div></section>';
  });
  return h+'<button type="button" class="sv-btn ghost wide" data-act="band-add">+ Ajouter une tranche</button>';
}

/* ---------- Transferts (21-dic, version E) : billets pour les trajets spéciaux, règle graduée des tranches, listes claires ---------- */
const TI={
plane:'<path d="M2.5 19h19M10.2 13.6 6 15.4 4 13.9l2.2-1.1-2-3.4 1.6-.7 3.1 2.7 4.6-2.2-3.6-5.7 2.2-.9 6 5.2 3.4-1.6c.9-.4 1.9 0 2.2.9.2.6-.1 1.3-.7 1.6z"/>',
road:'<path d="M5 21 9 3M19 21 15 3M12 5v2M12 11v2M12 17v2"/>',clock:'<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
car:'<path d="M3 16.5V12l2.2-5A2 2 0 0 1 7 5.8h10a2 2 0 0 1 1.8 1.2L21 12v4.5a1 1 0 0 1-1 1h-1.5M3 16.5a1 1 0 0 0 1 1h1.5M8.5 17.5h7M3.5 12h17"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
van:'<path d="M2.5 17V8a2 2 0 0 1 2-2H15l4.5 5H21a.5.5 0 0 1 .5.5V17a.5.5 0 0 1-.5.5h-1.5M2.5 17a.5.5 0 0 0 .5.5h1.8M8.6 17.5h7M2.5 11h17M10 6v5"/><circle cx="6.8" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/>',
short:'<circle cx="6" cy="17" r="2.5"/><circle cx="18" cy="7" r="2.5"/><path d="M8.2 15.6 15.8 8.4"/>',route:'<circle cx="6" cy="6" r="2.5"/><circle cx="18" cy="18" r="2.5"/><path d="M8.5 6H15a3 3 0 0 1 0 6H9a3 3 0 0 0 0 6h6.5"/>',
gem:'<path d="M6.5 4h11l3.5 5-9 11-9-11zM3 9h18M9.5 4 8 9l4 11 4-11-1.5-5"/>',hotel:'<path d="M4 21V5.5A1.5 1.5 0 0 1 5.5 4h9A1.5 1.5 0 0 1 16 5.500V21M16 10h2.500A1.500 1.500 0 0 1 20 11.500V21M2.500 21h19M8 8h1M11.500 8h1M8 11.500h1M11.500 11.500h1M8 15h1M11.500 15h1M9 21v-2.500h2V21"/>',search:'<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.500 4.500"/>',photo:'<rect x="3" y="5" width="18" height="14" rx="2.5"/><circle cx="8.5" cy="10" r="1.6"/><path d="m4 17 5-4.5 3.5 3 3-2.5 4.5 4"/>',back:'<path d="m15 6-6 6 6 6"/>',plus:'<path d="M12 5v14M5 12h14"/>',chev:'<path d="m9 6 6 6-6 6"/>',up:'<path d="m6 15 6-6 6 6"/>',down:'<path d="m6 9 6 6 6-6"/>'};
const tsvg=(n,c)=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"'+(c?' class="'+c+'"':'')+'>'+TI[n]+'</svg>';
const vIcon=v=>/van|minivan|vito|classe|h1|scudo|bus/i.test((v.id||'')+' '+(v.n||''))||+v.seats>4?'van':'car';
/* ---------- Hôtels de luxe : supplément ajouté à chaque trajet qui part d'un de ces hôtels ou y arrive (même règle que lux_fare() côté serveur) ----------
   Document tarif/conf, clé lux : {on, price, list:[{n, lat, lng, r (mètres), price (propre, facultatif), ref (même hôtel dans le catalogue), on}]}. Chaque geste enregistre tout de suite. */
const LXR=[[100,'Riad · 100 m','Riad','100 m'],[200,'Hôtel · 200 m','Hôtel','200 m'],[400,'Grand domaine · 400 m','Grand domaine','400 m']];
const lxM=(a,b,p,q)=>{const r=d=>d*Math.PI/180,h=Math.sin(r(p-a)/2)**2+Math.cos(r(a))*Math.cos(r(p))*Math.sin(r(q-b)/2)**2;return 2*6371000*Math.asin(Math.min(1,Math.sqrt(h)))};
const lxOn=v=>![false,0,'0','off','non'].includes(v);
function lux(){const x=rawConf().lux,o=x&&typeof x==='object'?x:{};return {on:lxOn(o.on),price:Math.round(+String(o.price??'').replace(',','.'))>0?Math.round(+String(o.price).replace(',','.')):50,list:(Array.isArray(o.list)?o.list:[]).filter(h=>h&&h.n&&+h.lat&&+h.lng).map(h=>({n:String(h.n),lat:+h.lat,lng:+h.lng,r:LXR.some(z=>z[0]===+h.r)?+h.r:200,...(+h.price>0?{price:Math.round(+h.price)}:{}),...(h.ref?{ref:String(h.ref)}:{}),on:lxOn(h.on)}))}}
async function luxSave(x,quiet){const ok=await S.save('tarif','conf',{...rawConf(),lux:x});draw();if(!ok||!quiet)saved(ok);return ok}
function luxRes(){
  const st=A.lx||{},L=st.res||[];
  return L.map((p,i)=>'<li><button type="button" class="rr" data-act="lx-pick" data-i="'+i+'"><span>'+esc(p.name)+'</span><small>'+esc(p.sub||p.city||'')+'</small></button></li>').join('')+
    (st.busy?'<li class="sp-none">Recherche…</li>':L.length||(st.q||'').trim().length<2?'':'<li class="sp-none">Aucun résultat</li>');
}
let lxT=0,lxN=0;
const lxSes=()=>(A.lx.ses=A.lx.ses||Math.random().toString(36).slice(2)+Date.now().toString(36));
function luxSearch(){
  const q=(A.lx.q||'').trim(),me=++lxN,have=lux().list,put=()=>{const u=root.querySelector('#lx-res');if(u)u.innerHTML=luxRes()};
  clearTimeout(lxT);
  const loc=q.length<2?[]:Loc.search(q,'','').filter(l=>l.type==='hotel'&&!have.some(h=>h.ref===l.id)).slice(0,4).map(l=>({name:l.name,city:l.city,sub:'Hôtel · '+l.city,lat:l.lat,lng:l.lng,ref:l.id}));
  A.lx.res=loc;A.lx.busy=q.length>=3;put();
  if(q.length<3)return;
  lxT=setTimeout(async()=>{
    let d=null;try{d=await S.api('GET','/api/lieux?'+new URLSearchParams({q,s:lxSes(),l:'fr'}))}catch(e){}
    if(me!==lxN||!A.lx)return;
    const g=((d&&d.r)||[]).map(p=>({name:p.name,city:p.city||'',sub:p.sub||p.city||'',gid:String(p.id).replace(/^g:/,'')}));
    A.lx.res=(g.length?g:loc).slice(0,7);   /* Google d'abord : ce sont les mêmes lieux que ceux que le client choisit sur le site */A.lx.busy=false;put();
  },280);
}
/* même hôtel dans le catalogue du site (nom contenu dans l'autre, à moins de 1,5 km) : ses coordonnées comptent aussi pour le supplément */
function luxTwin(n,lat,lng){const k=nz(n);return (Loc.list().find(l=>l.type==='hotel'&&lxM(lat,lng,l.lat,l.lng)<=1500&&(k.includes(nz(l.name))||nz(l.name).includes(k)))||{}).id||''}
function luxSec(){
  const x=lux(),st=A.lx||{},n=x.list.filter(h=>h.on).length;
  return '<section class="tr-sec lx'+(x.on?'':' lx-off')+'"><div class="tr-st"><h3>Hôtels de luxe</h3><span>supplément par trajet</span></div><div class="tr-gc rr">'+
   '<div class="tr-it lx-top"><span class="tr-ic rr c">'+tsvg('gem')+'</span><span class="tr-w"><b>Supplément</b><small>Au départ ou à l\'arrivée d\'un hôtel de la liste</small></span>'+
    '<label class="lx-pr"><span>+</span><input class="rr" data-lxp="g" inputmode="numeric" value="'+esc(x.price)+'" aria-label="Supplément (MAD)"><span>MAD</span></label>'+
    '<button type="button" class="sp-sw rr" role="switch" aria-checked="'+x.on+'" aria-label="Actif" data-act="lx-on"></button></div>'+
   x.list.map((h,i)=>{const op=st.open===i;
     return '<div class="lx-row'+(h.on?'':' off')+(op?' open':'')+'"><div class="tr-it"><button type="button" class="tr-fm" data-act="lx-open" data-i="'+i+'" aria-expanded="'+op+'"><span class="tr-ic rr">'+tsvg('hotel')+'</span><span class="tr-w"><b>'+esc(h.n)+'</b><small>'+(LXR.find(z=>z[0]===h.r)||LXR[1])[1]+'</small></span></button>'+
      '<span class="tr-v">+ '+money(h.price||x.price)+'</span><button type="button" class="sp-sw rr" role="switch" aria-checked="'+h.on+'" aria-label="Actif" data-act="lx-hon" data-i="'+i+'"></button></div>'+
      (op?'<div class="lx-ed"><div class="sp-el">Zone autour de l\'hôtel</div><div class="sp-seg rr" role="group" aria-label="Zone autour de l\'hôtel">'+LXR.map(z=>'<button type="button" class="rr'+(z[0]===h.r?' on':'')+'" data-act="lx-r" data-i="'+i+'" data-v="'+z[0]+'"><b>'+z[2]+'</b><small>'+z[3]+'</small></button>').join('')+'</div>'+
       '<label class="lx-own"><span>Supplément propre à cet hôtel</span><span class="lx-pr"><span>+</span><input class="rr" data-lxp="'+i+'" inputmode="numeric" value="'+esc(h.price||'')+'" placeholder="'+esc(x.price)+'" aria-label="Supplément propre à cet hôtel (MAD)"><span>MAD</span></span></label>'+
       '<div class="lx-act"><button type="button" class="sv-txt x" data-act="lx-del" data-i="'+i+'">Retirer de la liste</button><a class="tr-lk" href="https://www.google.com/maps/search/?api=1&query='+h.lat+','+h.lng+'" target="_blank" rel="noopener">Voir sur la carte</a></div></div>':'')+'</div>'}).join('')+
   (x.list.length?'':'<p class="tr-empty lx-none">Aucun hôtel pour le moment : aucun supplément n\'est appliqué.</p>')+
   '</div>'+
   (st.add?'<div class="lx-find rr"><label class="lx-q">'+tsvg('search')+'<input class="rr" id="lx-q" type="search" autocomplete="off" placeholder="Nom de l\'hôtel ou du riad" value="'+esc(st.q||'')+'" aria-label="Chercher un hôtel"></label><ul class="sp-res" id="lx-res">'+luxRes()+'</ul><button type="button" class="tr-lk" data-act="lx-add">Fermer</button></div>'
    :'<button type="button" class="tr-add rr" data-act="lx-add">'+tsvg('plus')+'Ajouter un hôtel</button>')+
   '<p class="tr-hint">'+(x.on?(n?'S\'ajoute au prix de chaque trajet, une seule fois, pour tous les véhicules. Aller-retour : sur l\'aller et sur le retour.':'Ajoutez les hôtels et riads concernés.'):'Désactivé : aucun supplément n\'est appliqué.')+'</p></section>';
}
/* ---------- Courbe de prix : un seul calcul pour tous les trajets (même règle que curve_conf()/curve_price() du serveur et que curvePrice() de transfer.js) ----------
   Document tarif/conf, clé curve : {on, b, c, e, a, min, amin, m:{véhicule: coefficient}}. Chaque changement s'enregistre tout de suite. */
/*CURVE:start*/
const CV0={on:true,b:65,c:15,e:.85,a:0,min:140,amin:190,m:{minivan:1.28,classev:1.85,landcruiser:2.15}};
function cvConf(){
  const r0=rawConf().curve,r=r0&&typeof r0==='object'?r0:{},f=(k,lo,hi)=>{const v=parseFloat(String(r[k]).replace(',','.'));return isFinite(v)&&v>=lo&&v<=hi?v:CV0[k]},m={};
  Object.entries(r.m&&typeof r.m==='object'?r.m:CV0.m).forEach(([k,x])=>{x=parseFloat(String(x).replace(',','.'));if(x>=.5&&x<=10)m[String(k).replace(/[^a-z0-9_-]/gi,'')]=x});
  return {on:![false,0,'0','off','non'].includes(r.on),b:f('b',0,2000),c:f('c',0,200),e:f('e',.3,1.2),a:f('a',0,1000),min:Math.round(f('min',0,5000)),amin:Math.round(f('amin',0,5000)),m};
}
const cvR5=x=>Math.round(x/5)*5;
const cvPrice=(cv,km,air,m)=>cvR5(Math.max(air?cv.amin:cv.min,cvR5(cv.b+cv.c*Math.pow(km,cv.e)+(air?cv.a:0)))*m);
/*CURVE:end*/
const cvKmEq=k=>(Math.min(k,100)*7+Math.max(0,Math.min(k,200)-100)*5.5+Math.max(0,k-200)*3.5)/7.7;
function cvOld(km,air,out){   /* prix de la berline AVANT la courbe : tranches (aéroport ou ville), sinon prix au km entre villes */
  const ref=((SV().fleet||[])[0]||{}).id,bs=((SV().tarif||[]).find(y=>y.id===(air?'air':'city'))||{}).bands||[];
  if(!out){const b=bs.slice().sort((x,y)=>x.km-y.km).find(x=>km<=x.km);if(b)return +((b.p||{})[ref])||0}
  return Math.round(cvKmEq(km)*(+tconf().rate||7.7));
}
const CVEX=[['Aéroport → hôtel à Marrakech',6,1,0],['Hôtel → hôtel à Marrakech',4,0,0],['Aéroport → Agafay',27,1,0],['Marrakech → Essaouira',185,0,1],['Marrakech → Casablanca',230,0,1],['Marrakech → Fès',525,0,1]];
async function cvSave(x,quiet){const ok=await S.save('tarif','conf',{...rawConf(),curve:x});draw();if(!ok||!quiet)saved(ok);return ok}
function cvSec(){
  const x=cvConf(),F=SV().fleet||[],inp=(k,l,v,u)=>'<label class="cv-f"><span>'+l+'</span><span class="lx-pr"><input class="rr" data-cv="'+k+'" inputmode="decimal" value="'+esc(String(v).replace('.',','))+'" aria-label="'+esc(l)+'"><span>'+u+'</span></span></label>';
  const mOf=v=>(x.m[v.id]??1);
  return '<section class="tr-sec cv'+(x.on?'':' lx-off')+'"><div class="tr-st"><h3>Courbe de prix</h3><span>un seul calcul pour tous les trajets</span></div><div class="tr-gc rr">'+
   '<div class="tr-it lx-top"><span class="tr-ic rr c">'+tsvg('route')+'</span><span class="tr-w"><b>Courbe active</b><small>Prix de la berline = base + prix par km × km^courbure</small></span>'+
    '<button type="button" class="sp-sw rr" role="switch" aria-checked="'+x.on+'" aria-label="Actif" data-act="cv-on"></button></div>'+
   '<div class="cv-g">'+inp('b','Base',x.b,'MAD')+inp('c','Prix par km',x.c,'MAD')+inp('e','Courbure',x.e,'')+inp('a','Extra aéroport',x.a,'MAD')+inp('min','Minimum',x.min,'MAD')+inp('amin','Minimum avec aéroport',x.amin,'MAD')+'</div>'+
   '<div class="cv-g cv-v">'+F.map((v,i)=>i?'<label class="cv-f"><span>'+esc(v.n)+' ×</span><span class="lx-pr"><input class="rr" data-cvm="'+esc(v.id)+'" inputmode="decimal" value="'+esc(String(mOf(v)).replace('.',','))+'" aria-label="Coefficient '+esc(v.n)+'"></span></label>':'<div class="cv-f"><span>'+esc(v.n)+' ×</span><b>1 (référence)</b></div>').join('')+'</div></div>'+
   '<div class="cv-ex rr"><div class="cv-eh"><b>Exemples (berline)</b><span>avant → après</span></div>'+CVEX.map(e=>{const o=cvOld(e[1],!!e[2],!!e[3]),n=x.on?cvPrice(x,e[1],!!e[2],1):o,d=o?Math.round((n/o-1)*100):0;
     return '<div class="cv-er"><span><b>'+e[0]+'</b><small>'+e[1]+' km'+(e[2]?' · aéroport':'')+'</small></span><span class="cv-p">'+money(o)+' → <b>'+money(n)+'</b>'+(d&&x.on?' <i class="'+(d>0?'up':'dn')+'">'+(d>0?'+':'')+d+' %</i>':'')+'</span>'+
     '<small class="cv-o">'+F.slice(1).map(v=>esc(v.n)+' '+money(x.on?cvPrice(x,e[1],!!e[2],mOf(v)):0)).join(' · ')+'</small></div>'}).join('')+'</div>'+
   '<p class="tr-hint">'+(x.on?'Courbe active : les tranches « Aéroport » et « Ville » ci-dessous et le prix au km entre villes (« Villes : prix au km et délais ») ne s\'appliquent plus. Restent en vigueur : les trajets spéciaux, les paires fixes (kilomètres), le suppléments des hôtels de luxe, les offres flash et les délais. Un prix fixe (court trajet, trajet spécial) ne descend jamais sous le minimum.':'Courbe désactivée : les tranches et le prix au km s\'appliquent comme avant.')+'</p></section>';
}
function trView(){
  const c=tconf(),F=SV().fleet||[],k=A.tk||'air',doc=(SV().tarif||[]).find(y=>y.id===k)||{bands:[]};
  const T=(doc.bands||[]).slice().sort((a,b)=>a.km-b.km),bi=Math.min(A.tb||0,Math.max(0,T.length-1)),cur=T[bi],tot=T.length?T[T.length-1].km:0;
  const kind=x=>!x||!x.v?'':x.t==='place'?'Ce lieu seulement':'Toute la ville';
  const pt=x=>'<span class="tr-pt"><small>'+kind(x)+'</small><b>'+esc(spName(x)||'…')+'</b></span>';
  const row=(ic,cl,t,sub,v,a)=>'<button type="button" class="tr-it rr" '+a+'><span class="tr-ic rr'+(cl?' '+cl:'')+'">'+tsvg(ic)+'</span><span class="tr-w"><b>'+t+'</b>'+(sub?'<small>'+sub+'</small>':'')+'</span><span class="tr-v">'+v+'</span>'+tsvg('chev','tr-ch')+'</button>';
  const sp=c.special||[];
  return '<div class="tr">'+
  '<div class="tr-hd"><h2>Transferts</h2><p>Tout ce qui fixe le prix d\'un trajet.</p></div>'+
  '<section class="tr-sec"><div class="tr-st"><h3>Trajets spéciaux</h3><span>prioritaires sur tout</span></div>'+
   sp.map((r,i)=>{const on=r.on!==false;return '<div class="tr-tk rr'+(on?'':' off')+'"><button type="button" class="tr-tp" data-act="tr-sp" data-i="'+i+'"><span class="tr-rail"><i class="rr f"></i><b></b><i class="rr"></i></span>'+pt(r.from)+pt(r.to)+'</button>'+
     '<div class="tr-bt"><span><span class="tr-p">'+money(+r.price||0)+'</span><span class="tr-dr">'+(r.both===false?'→ aller seulement':'⇄ aller et retour')+' · tous véhicules</span></span><button type="button" class="sp-sw rr" role="switch" aria-checked="'+on+'" aria-label="Actif" data-act="tr-spon" data-i="'+i+'"></button></div></div>'}).join('')+
   (sp.length?'':'<p class="tr-empty">Aucun trajet spécial pour le moment.</p>')+
   '<button type="button" class="tr-add rr" data-act="tr-spadd">'+tsvg('plus')+'Ajouter un trajet spécial</button></section>'+
  luxSec()+cvSec()+
  '<section class="tr-sec'+(cvConf().on?' cv-offsec':'')+'"><div class="tr-st"><h3>Prix par distance</h3><span>par véhicule</span></div>'+(cvConf().on?'<p class="tr-hint cv-warn">Ces tranches ne s\'appliquent plus tant que la courbe est active (voir « Courbe de prix »).</p>':'')+
   '<div class="sp-seg rr tr-seg" role="group" aria-label="Type de transfert"><button type="button" class="rr'+(k==='air'?' on':'')+'" data-act="tr-k" data-v="air">Aéroport</button><button type="button" class="rr'+(k==='city'?' on':'')+'" data-act="tr-k" data-v="city">Ville</button></div>'+
   '<div class="tr-rul rr">'+(T.length?'<div class="tr-trk">'+T.map((b,i)=>{const w=(b.km-(i?T[i-1].km:0))/(tot||1)*100;return '<button type="button" class="rr'+(i===bi?' on':'')+'" data-act="tr-b" data-i="'+i+'" style="flex:'+Math.max(w,13)+'">'+b.km+'<small>km</small></button>'}).join('')+'</div>'+
    '<div class="tr-ax"><span>0 km</span><span>'+tot+' km</span></div>'+
    '<div class="tr-bh"><b>'+(bi?'De '+T[bi-1].km+' à '+cur.km+' km':'Jusqu\'à '+cur.km+' km')+'</b><button type="button" class="tr-lk" data-act="tarif" data-id="'+k+'">Modifier les tranches</button></div>'+
    '<div class="tr-vp">'+F.map(v=>'<label class="rr"><span class="tr-ic rr">'+tsvg(vIcon(v))+'</span><span class="tr-vn">'+esc(v.n)+'</span><input class="rr" data-tp="'+esc(v.id)+'" inputmode="numeric" value="'+esc((cur.p||{})[v.id]??'')+'" placeholder="—" aria-label="Prix '+esc(v.n)+'"></label>').join('')+'</div>'+
    '<p class="tr-hint">Vide = véhicule non proposé sur cette distance.</p><button type="button" class="sv-btn tr-save" data-act="tr-bsave" hidden>Enregistrer ces prix</button>'
    :'<p class="tr-empty">Aucune tranche.</p><button type="button" class="tr-lk" data-act="tarif" data-id="'+k+'">Créer les tranches</button>')+'</div></section>'+
  '<section class="tr-sec"><div class="tr-st"><h3>Autres règles</h3></div><div class="tr-gc rr">'+
   row('short','c','Court trajet en ville','Moins de '+c.short_km+' km, même ville',c.short_on==='off'?'Désactivé':money(+c.short_price||0),'data-act="tarif" data-id="conf"')+
   row('road','','Entre deux villes','Prix au km, par ville de départ',String(+c.rate||7.7).replace('.',',')+' MAD','data-act="tarif" data-id="conf"')+
   row('clock','','Délai minimum','Aéroport · ville · hors ville',c.lead_air+' · '+c.lead_city+' · '+c.lead_out+' min','data-act="tarif" data-id="conf"')+'</div></section>'+
  '<section class="tr-sec"><div class="tr-st"><h3>Flotte</h3><button type="button" class="tr-lk" data-act="new">+ Ajouter un véhicule</button></div><div class="tr-gc rr">'+
   F.map((v,i)=>'<div class="tr-it tr-fl" data-row="'+esc(v.id)+'"><button type="button" class="tr-fm" data-act="edit" data-id="'+esc(v.id)+'"><span class="tr-ic rr">'+tsvg(vIcon(v))+'</span><span class="tr-w"><b>'+esc(v.n)+'</b><small>'+(+v.seats||0)+' places · '+(+v.bags||0)+' valises</small></span></button>'+
     '<span class="tr-ord"><button type="button" class="rr" data-act="up" data-id="'+esc(v.id)+'" aria-label="Monter"'+(i?'':' disabled')+'>'+tsvg('up')+'</button><button type="button" class="rr" data-act="down" data-id="'+esc(v.id)+'" aria-label="Descendre"'+(i<F.length-1?'':' disabled')+'>'+tsvg('down')+'</button></span></div>').join('')+
   '</div><p class="tr-hint">L\'ordre de la flotte est l\'ordre d\'affichage sur le site.</p></section></div>';
}
function spEdit(i,neu){
  const d=clone(tconf());delete d.id;delete d.o;d.pairs=(d.pairs||[]).map(p=>({...p}));d.cities=(d.cities||[]).map(r=>({...r}));
  d.special=(d.special||[]).map(r=>({...r,fn:(r.from&&r.from.n)||'',tn:(r.to&&r.to.n)||'',fk:spKey(r.from),tk:spKey(r.to),both:r.both!==false,on:r.on!==false}));
  if(neu)d.special.push({from:{},to:{},fk:'',tk:'',ft:'c',tt:'p',price:'',both:true,on:true});
  A.ed={kind:'tarif',id:'conf',d,before:null,only:'special'};A.spQ={};A.spOpen=neu?d.special.length-1:i;draw();scrollTo(0,0);
}
function rawConf(){const x=clone((SV().tarif||[]).find(y=>y.id==='conf')||{});delete x.id;delete x.o;return x}
function places(){
  const L=SV().loc||[],Z=Loc.zones();
  return '<div class="sv-head" style="margin-top:28px"><h2>Lieux ajoutés</h2></div><p class="sv-hint">Le site connaît déjà les aéroports, gares, quartiers et grands hôtels du Maroc. Ajoutez ici vos adresses habituelles (riads, hôtels partenaires) : elles sortent dans la recherche des transferts.</p>'+
   '<section class="sv-sec"><div class="sv-3"><label class="sv-f"><span>Nom du lieu</span><input id="pl-n" placeholder="Riad Dar Driss"></label><label class="sv-f"><span>Type</span><select id="pl-t"><option value="hotel">Hôtel ou riad</option><option value="autre">Autre adresse</option></select></label>'+
   '<label class="sv-f"><span>Quartier ou ville</span><select id="pl-z">'+Z.map(z=>'<option value="'+z.id+'">'+esc(z.city+' · '+z.name)+'</option>').join('')+'</select></label></div><button type="button" class="sv-btn" data-act="pl-add">Ajouter ce lieu</button></section>'+
   (L.length?'<ul class="sv-blocks sv-sec">'+L.map(p=>{const z=Loc.get(p.ref);return '<li><div><b>'+esc(p.n)+'</b><span>'+esc((p.t==='hotel'?'Hôtel ou riad':'Adresse')+(z?' · '+z.city+', '+z.name:''))+'</span></div><button type="button" class="sv-txt x" data-act="pl-del" data-id="'+esc(p.id)+'">Retirer</button></li>'}).join('')+'</ul>':'');
}
/* retour + nom de la fiche ouverte */
function edBar(){
  const e=A.ed;if(e.kind==='site')return '';
  const nm=e.kind!=='tarif'&&e.id?(e.before&&(e.kind==='crew'?crewName(e.before):e.before.name||e.before.n))||'':'';
  return '<div class="ed-top'+(nm?' nm':'')+'"><button type="button" data-act="cancel">'+tsvg('back')+(e.kind==='acc'?'Logements':e.kind==='exc'?'Excursions':e.kind==='crew'?'Page Équipe':'Transferts')+'</button>'+(nm?'<h1>'+esc(nm)+'</h1>':'')+'</div>'}
const binBtn=(e,t)=>e.id&&canStore()&&!GST&&!(RCP&&e.kind==='acc')?'<div class="ed-bin"><button type="button" class="sv-txt x" data-act="del" data-id="'+esc(e.id)+'">Mettre '+t+' à la corbeille</button></div>':'';
const dirty=()=>!!A.ed&&A.ed.snap!=null&&(A.busy>0||JSON.stringify(A.ed.d)!==A.ed.snap);
const leave=()=>dirty()?ask('Quitter sans enregistrer les changements ?','Quitter'):Promise.resolve(true);
function editor(){
  const e=A.ed,d=e.d;e.lists=[];let h='';
  if(e.kind==='crew'&&!d.lg)d.lg=Object.fromEntries(CWL.map(([k])=>[k,(d.l||[]).includes(k)?'1':'']));
  const title=e.kind==='site'?'Réglages du site':e.kind==='tarif'?(e.id==='air'?'Tarifs aéroport':e.id==='conf'?(e.only==='special'?'Trajets spéciaux':'Distance et longs trajets'):'Tarifs ville'):e.id?'Modifier':META[e.kind].neu;
  h+='<form id="sv-form" novalidate><div class="sv-head"><h2>'+title+'</h2></div>';
  if(e.kind==='tarif')h+=tarifEd(d);
  else if(e.kind==='acc'){
    h+=promoSw(e,d)+'<section class="sv-sec"><h3>La résidence</h3>'+fld('Nom','name',d.name)+fld('Quartier, ville','loc',d.loc,{ph:'Marrakech, Guéliz'})+fld('Présentation','about',d.about,{area:4,max:320,hint:'Deux phrases suffisent : où se trouve la résidence, et son caractère. Pas de liste d\'équipements ni de distances (maximum 320 caractères).'})+
      pinCard(d)+'<p class="sv-hint">Le prix « à partir de » se calcule tout seul avec le prix le plus bas des appartements. L\'étoile ★ sur une photo en fait la photo de couverture.</p></section>';
    if(!e.open)e.open=new Set(d.units.length===1?[d.units[0].id]:[]);
    h+='<div class="ed-lab"><h3>Appartements</h3><span>'+d.units.length+'</span></div>';
    d.units.forEach((u,i)=>{
      h+='<details class="un" data-unit="'+esc(u.id)+'"'+(e.open.has(u.id)?' open':'')+'><summary>'+(u.ph[0]?'<img class="it-ph" src="'+img(u.ph[0])+'" alt="">':'<span class="it-ph no">'+tsvg('photo')+'</span>')+
       '<span class="tr-w"><b>'+(esc(u.n)||'Nouvel appartement')+'</b><small>'+(u.ph.length?u.ph.length+(u.ph.length>1?' photos':' photo'):'sans photo')+'</small></span><span class="it-p">'+(+u.p?'<b>'+money(+u.p)+'</b><small>la nuit</small>':'<small>Prix à fixer</small>')+'</span>'+tsvg('down','tr-ch')+'</summary>'+
       '<div class="un-b"><div class="un-s"><h4>Info de l\'appartement</h4><div class="sv-2">'+fld('Nom','units.'+i+'.n',u.n)+fld('Prix par nuit (MAD)','units.'+i+'.p',u.p||'',{num:1})+'</div>'+
       fld('Description','units.'+i+'.about',u.about||'',{area:3,max:220,hint:'Une ou deux phrases : l\'ambiance, la vue, ce qui le rend différent. Affichée sur la fiche, sous le nom.'})+
       fld('Couchages et équipement','units.'+i+'.b',u.b,{area:2,hint:'Une ligne par pièce, par exemple « Chambre 1 : lit double ».'})+'</div>'+
       '<div class="un-s"><h4>Emplacement</h4>'+fld('Repère à afficher','units.'+i+'.loc',u.loc||'',{max:90,ph:'Résidence Prestigia, Corail 27',hint:'Laissé vide, le site affiche le quartier de la résidence.'})+pinCard(d,i)+'</div>'+
       '<div class="un-s"><h4>Photos</h4>'+grid(u.ph,{cover:true})+'</div><button type="button" class="sv-txt x" data-act="unit-del" data-i="'+i+'">Retirer cet appartement</button></div></details>';
    });
    h+='<button type="button" class="sv-btn ghost wide" data-act="unit-add">+ Ajouter un appartement</button>'+binBtn(e,'cette résidence');
  }else if(e.kind==='exc'){
    h+=promoSw(e,d)+'<section class="sv-sec"><h3>L\'essentiel</h3>'+fld('Nom','n',d.n)+
      sel('Type','t',d.t||'exc',[['exc','Excursion : le chauffeur emmène et ramène le client'],['att','Attraction : une activité sur place (quad, chameau, parapente…)']])+
      '<div class="sv-2">'+fld('Durée','d',d.d,{ph:'8 h'})+fld('Lieu (attractions)','w',d.w,{ph:'Palmeraie, Marrakech'})+'</div>'+
      sel('Disponibilité','soldout',d.soldout?'1':'',[['','Disponible : on peut réserver'],['1','Complet : affiché « Complet », réservation impossible (site et serveur)']])+
      sel('Excursion Spéciale','special',d.special?'1':'',[['','Non : fiche normale'],['1','Oui : grande carte dorée en haut de la section (une seule à la fois)']])+'</section>'+
      '<section class="sv-sec"><h3>Paramètres de prix</h3><div class="sv-2">'+fld('En groupe, par personne (MAD)','g',d.g||'',{num:1,ph:'Facultatif',hint:'Si rempli, le client choisit Privée ou En groupe.'})+fld('Privée, prix (MAD)','p',d.p||'',{num:1,hint:'Prix fixe pour les personnes incluses. Sans frais par voyageur supplémentaire, c\'est un prix par personne.'})+
      fld('Personnes incluses dans le prix privé','pn',d.pn||'',{num:1,ph:'2',hint:'De 1 à ce nombre de personnes, le client paie le prix privé.'})+fld('Frais par voyageur supplémentaire (MAD)','pe',d.pe??'',{num:1,ph:'200',hint:'Pour chaque personne au-delà. Vide : le prix privé se compte par personne.'})+'</div></section>'+
      '<section class="sv-sec"><h3>Places</h3><div class="sv-2">'+
      fld('Personnes minimum','min',d.min||'',{num:1,ph:'1',hint:'En dessous, la réservation est refusée et le client voit une phrase d\'explication.'})+fld('Personnes maximum','max',d.max||'',{num:1,ph:'20'})+'</div>'+(+d.g>0?'<div class="sv-2">'+fld('Privée : minimum de personnes','pmin',d.pmin||'',{num:1,ph:'Comme le minimum ci-dessus',hint:'Vide : le minimum ci-dessus vaut pour les deux formules.'})+fld('Privée : maximum de personnes','pmax',d.pmax||'',{num:1,ph:'4',hint:'Vide : 4 personnes au maximum en privé. Jusqu\'à 30.'})+'</div>':'')+fld('Places par jour','cap',d.cap||'',{num:1,ph:'Sans limite',hint:'Total de personnes acceptées chaque jour, en groupe et en privé. Le jour se ferme seul quand il est complet, et le site annonce les dernières places. Vide : sans limite.'})+'</section>'+
      '<section class="sv-sec"><h3>Réservation et fiche</h3>'+
      sel('Prise en charge','pick',d.pick||'',[['','Libre : le client écrit l\'hôtel ou l\'adresse'],['geo','Lieu Google : le client choisit son hébergement dans la liste, retour au même endroit']])+
      fld('Horaires proposés','slots',slotTxt(d.slots),{area:2,hint:'Un horaire par ligne (par exemple « Au lever du soleil »). Vide : pas de choix d\'horaire. Le client en choisit un à la réservation.'})+
      fld('Présentation courte','s',d.s,{area:2,max:150,hint:'Une ou deux phrases, affichées sur la carte et en haut de la fiche.'})+fld('Description','more',d.more,{area:4,max:420,hint:'Facultatif. Un court paragraphe de plus, visible seulement dans la fiche.'})+'<div class="sv-2" style="align-items:start">'+fld('Compris dans le prix','inc',d.inc,{area:5,hint:'Un élément par ligne, par exemple « Transport aller-retour ».'})+fld('Non compris dans le prix','ninc',d.ninc,{area:5,hint:'Un élément par ligne, par exemple « Déjeuner et boissons ». Vide : la rubrique n\'apparaît pas.'})+'</div>'+fld('Points forts','hl',d.hl,{area:4,hint:'Trois à cinq lignes courtes, une par ligne. Vide : la rubrique n\'apparaît pas.'})+'<div class="sv-2" style="align-items:start">'+fld('À emporter','take',d.take,{area:3,hint:'Une ligne par objet, par exemple « Eau ». Facultatif.'})+fld('Bon à savoir','know',d.know,{area:3,hint:'Une ligne par conseil. Facultatif.'})+'</div>'+fld('Lieu de rendez-vous','meet',d.meet,{area:2,hint:'Première ligne : le nom du lieu. Ligne suivante : l\'adresse. Vide : le client est pris en charge à son hébergement.'})+fld('Rendez-vous sur la carte','mgeo',d.mgeo,{ph:'31.6295, -7.9811',hint:'Latitude, longitude du lieu de rendez-vous. Vide : pas de carte.'})+'<div class="sv-2" style="align-items:start">'+fld('Ne peuvent pas participer','nope',d.nope,{area:3,hint:'Une ligne par cas. Vide : la rubrique n\'apparaît pas.'})+fld('Interdit sur place','ban',d.ban,{area:3,hint:'Une ligne par interdiction. Facultatif.'})+'</div>'+(d.t==='att'?'':fld('Destination sur la carte','geo',d.geo,{ph:'31.5085, -9.7595',hint:'Latitude, longitude du lieu visité (clic droit sur Google Maps, puis copier les chiffres). Vide : pas de carte.'}))+'</section>'+
      '<section class="sv-sec"><h3>Promotion fixe</h3><p class="sv-hint">Pour tous les clients, sans code. Le site affiche le prix barré et l\'étiquette ; le paiement suit le prix réduit.</p>'+
      sel('Promotion active','promo.on',d.promo&&d.promo.on?'1':'',[['','Non'],['1','Oui']])+
      '<div class="sv-2">'+fld('Réduction (%)','promo.pct',(d.promo&&d.promo.pct)||'',{num:1,ph:'60'})+fld('Étiquette','promo.label',d.promo&&d.promo.label,{ph:'Offre de lancement'})+'</div>'+
      '<div class="sv-2">'+fld('Début (facultatif)','promo.from',d.promo&&d.promo.from,{type:'date'})+fld('Fin (facultatif)','promo.to',d.promo&&d.promo.to,{type:'date'})+'</div>'+
      '<p class="sv-hint">Sans dates, la promotion dure tant qu\'elle est active.</p>'+(d.promo&&(d.promo.on||d.promo.pct)?'<button type="button" class="sv-btn ghost danger-o" data-act="promo-del">Supprimer la promotion</button><p class="sv-hint">Pensez à « Enregistrer » en bas de la page.</p>':'')+'</section>'+
      '<section class="sv-sec"><h3>Photos ('+d.ph.length+')</h3>'+grid(d.ph,{first:'Principale'})+'</section>'+
      '<section class="sv-sec"><h3>Programme</h3>'+d.prog.map((p,i)=>'<div class="sv-prog">'+fld('Heure','prog.'+i+'.0',p[0],{ph:'9 h'})+fld('Étape','prog.'+i+'.1',p[1],{max:90})+'<button type="button" class="sv-txt x" data-act="prog-del" data-i="'+i+'" aria-label="Supprimer l\'étape">✕</button></div>').join('')+
      '<button type="button" class="sv-btn ghost" data-act="prog-add">+ Ajouter une étape</button></section>'+binBtn(e,'cette excursion');
  }else if(e.kind==='crew'){
    h+='<section class="sv-sec"><h3>Photo</h3><p class="sv-hint">Portrait en hauteur, visage bien visible. Demandez l\'accord de la personne avant de publier sa photo et son âge.</p><div class="crew-ph">'+one('ph',d.ph)+'</div></section>'+
      '<section class="sv-sec"><h3>La personne</h3><div class="sv-3">'+fld('Prénom','fn',d.fn)+fld('Nom','ln',d.ln)+fld('Âge','age',d.age||'',{num:1,ph:'Facultatif'})+'</div>'+
      sel('Affichage','off',d.off?'1':'',[['','Affiché sur le site'],['1','Masqué : la fiche reste ici, le site ne la reçoit pas']])+'</section>'+
      '<section class="sv-sec"><h3>Langues parlées</h3><div class="crew-l">'+CWL.map(([k,t])=>'<label><input type="checkbox" data-b="lg.'+k+'" data-on="1" data-off=""'+(d.lg[k]?' checked':'')+'><img src="'+esc((window.SV_IMG||'')+'img/flags/'+(CWF[k]||k)+'.svg')+'" alt="" width="26" height="19"><span>'+t+'</span></label>').join('')+'</div></section>'+
      '<section class="sv-sec"><h3>Niveau de guide-chauffeur</h3>'+sel('Niveau','lv',d.lv||'',CWV)+'</section>'+binBtn(e,'cette fiche');
  }else if(e.kind==='fleet'){
    h+='<section class="sv-sec"><h3>Le véhicule</h3>'+fld('Nom de la catégorie','n',d.n,{ph:'Berline standard'})+fld('Description','u',d.u,{area:2})+'<div class="sv-2">'+fld('Places passagers','seats',d.seats||'',{num:1})+fld('Valises','bags',d.bags||'',{num:1})+fld('Passagers minimum','min',d.min||'',{num:1,ph:'1',hint:'Vide : pas de minimum. Le véhicule n\'est proposé qu\'à partir de ce nombre.'})+'</div></section>'+
      '<p class="sv-hint">Les prix de ce véhicule se règlent dans Transferts, « Prix par distance ».</p>'+binBtn(e,'ce véhicule');
  }else{
    if(!Array.isArray(d.slides))d.slides=(SV().site.slides||[]).slice();
    h+='<section class="sv-sec"><h3>Accueil à l\'aéroport (« Voici ce que vous verrez »)</h3><p class="sv-hint">Photo du chauffeur avec un panneau vide : le site écrit dessus « Sabor Voyage » et le nom du client. Vide : la photo fournie.</p>'+one('greet',d.greet)+(d.greet?'<button type="button" class="sv-txt x" data-act="greet-reset">Revenir à la photo d\'origine</button>':'')+
      '<p class="sv-hint">Position du panneau dans votre photo, en % (gauche, haut, largeur, hauteur). Laissez vide pour afficher le nom sous la photo.</p><div class="sv-2">'+fld('Gauche (%)','greetPos.x',(d.greetPos||{}).x??'',{num:1})+fld('Haut (%)','greetPos.y',(d.greetPos||{}).y??'',{num:1})+fld('Largeur (%)','greetPos.w',(d.greetPos||{}).w??'',{num:1})+fld('Hauteur (%)','greetPos.h',(d.greetPos||{}).h??'',{num:1})+'</div></section>'+
      '<section class="sv-sec"><h3>Logo</h3><p class="sv-hint">Apparaît en haut de chaque page, sur la photo d\'accueil et en bas du site. PNG à fond transparent de préférence, en grand (1000 px de large ou plus).</p>'+'<div class="site-logo">'+one('logo',d.logo)+'</div>'+(d.logo?'<button type="button" class="sv-txt x" data-act="logo-reset">Revenir au logo d\'origine</button>':'')+'</section>'+
      '<section class="sv-sec"><h3>Page d\'accueil</h3><label class="sv-f"><span>Style du haut de page</span><select data-b="heroStyle">'+[['a','A · Nuit : fond brun foncé, logo'],['b','B · Affiche : fond safran, nom en grand'],['c','C · Rempart : fond terracotta, logo']].map(o=>'<option value="'+o[0]+'"'+((d.heroStyle||'a')===o[0]?' selected':'')+'>'+o[1]+'</option>').join('')+'</select><small>Pour comparer : saborvoyage.com/?portada=a, ?portada=b, ?portada=c</small></label>'+fld('Ligne sous le slogan','sub',d.sub,{area:2,hint:'Vide : « Transferts · Logements · Excursions, partout au Maroc »'})+'<div class="sv-lab">Photos du carrousel ('+d.slides.length+')</div><p class="sv-hint">Elles défilent derrière le logo. Les flèches changent l\'ordre. Photos larges (paysage) de préférence.</p>'+grid(d.slides)+'</section>'+
      '<section class="sv-sec"><h3>Coordonnées</h3><div class="sv-2">'+fld('Téléphone (appels, pas de WhatsApp)','tel1',d.tel1)+fld('Téléphone fixe du bureau (pas de WhatsApp)','tel2',d.tel2)+fld('Numéro WhatsApp (avec indicatif)','wa',d.wa,{ph:'+212 6…'})+'</div><p class="sv-hint">Le bouton WhatsApp flottant, le pied de page, les courriels et les demandes de groupe utilisent le numéro WhatsApp. Les deux autres numéros sont indiqués comme téléphone.</p>'+fld('E-mail','mail',d.mail)+fld('Adresse','addr',d.addr,{area:2})+'</section>'+
      '<section class="sv-sec"><h3>Mentions légales</h3><p class="sv-hint">Elles s\'affichent à la fin des conditions générales. La banque et le CMI les demandent pour activer le paiement.</p><div class="sv-2">'+fld('Raison sociale','raison',d.raison)+fld('Registre du commerce (RC)','rc',d.rc)+fld('ICE','ice',d.ice)+fld('Licence d\'agence de tourisme et de transport','licence',d.licence)+fld('Numéro de déclaration CNDP','cndp',d.cndp)+'</div></section>'+
      '<section class="sv-sec"><h3>Conditions générales de vente</h3><p class="sv-hint">Une ligne qui commence par ## est un titre. {addr}, {tel1} et {mail} sont remplacés par vos coordonnées.</p>'+fld('Texte','cgv',d.cgv||Legal.DEF,{area:18})+'</section>';
  }
  h+='<div class="sv-save">'+(A.busy?'<span class="sv-busy">Envoi des photos…</span>':'')+(e.kind==='site'?'':'<button type="button" class="sv-btn ghost" data-act="cancel">Annuler</button>')+'<button class="sv-btn"'+(A.busy?' disabled':'')+'>Enregistrer</button></div></form>';
  return h;
}

/* ---------- calendars ---------- */
const SRCS=['airbnb','booking','autre','manuel','site'];
const srcN=b=>b.src==='site'&&b.x?'Réservation externe':(SRC[b.src]||b.src);
function calKey(){return A.cal.acc+'--'+A.cal.unit}
function calOf(k){const c=SV().cal[k]||{};return {urls:{airbnb:'',booking:'',autre:'',...(c.urls||{})},blocks:(c.blocks||[]).slice(),sync:c.sync||{}}}
function calDoc(){return calOf(calKey())}
const cover=(blocks,s)=>blocks.filter(k=>k.a<=s&&s<k.b);
const cellCls=(blocks,s)=>{const c=cover(blocks,s);if(!c.length)return '';const src=new Set(c.map(x=>x.src));return src.size>1?' class="c-conf"':' class="b-'+esc(c[0].src)+'"'};
const cellTip=(blocks,s)=>cover(blocks,s).map(srcN).filter((v,i,a)=>a.indexOf(v)===i).join(' + ');
function conflictsOf(blocks,from){const o=[];blocks.forEach((x,i)=>blocks.slice(i+1).forEach(y=>{if(x.src===y.src)return;const a=x.a>y.a?x.a:y.a,b=x.b<y.b?x.b:y.b;if(a<b&&b>from)o.push({a,b,x:x.src,y:y.src})}));return o}
function ago(at){if(!at)return '';const m=Math.max(0,Math.round((Date.now()-Date.parse(at.replace(' ','T')+'Z'))/60000));return m<1?'à l\'instant':m<60?'il y a '+m+' min':m<1440?'il y a '+Math.round(m/60)+' h':'il y a '+Math.round(m/1440)+' j'}
const PLAT={airbnb:{n:'Airbnb',c:'#E8505B',g:'A',ph:'https://www.airbnb.fr/calendar/ical/…'},booking:{n:'Booking.com',c:'#1D4FA3',g:'B',ph:'https://ical.booking.com/v1/export?t=…'},autre:{n:'Autre plateforme',c:'#8A5BB5',g:'+',ph:'https://… (Abritel, Vrbo, Google Agenda…)'}};
/* estado de un enlace: ok (LINKED · SYNC), ko (erreur), off (non lié) */
function linkState(src,c){
  if(!c.urls[src])return {k:'off',t:'NON LIÉ'};
  const st=c.sync[src];
  if(!st)return {k:'wait',t:'ENREGISTRÉ · pas encore lu'};
  if(st.ok)return {k:'ok',t:'LINKED · SYNC '+ago(st.at)};
  return {k:'ko',t:'ERREUR · '+ago(st.tried)};
}
function unitDot(key){const c=calOf(key),ks=SRCS.slice(0,3).filter(s=>c.urls[s]).map(s=>linkState(s,c).k);return ks.includes('ko')?'ko':ks.length&&ks.every(k=>k==='ok')?'ok':ks.length?'wait':'off'}
function month(ym,blocks){
  const [y,m]=ym.split('-').map(Number),first=new Date(y,m-1,1),n=new Date(y,m,0).getDate(),off=(first.getDay()+6)%7;
  let h='<div class="sv-mo"><b>'+first.toLocaleDateString('fr-FR',{month:'long',year:'numeric'})+'</b><div class="sv-days"><i>L</i><i>M</i><i>M</i><i>J</i><i>V</i><i>S</i><i>D</i>'+'<span></span>'.repeat(off);
  for(let d=1;d<=n;d++){const s=ym+'-'+String(d).padStart(2,'0'),t=cellTip(blocks,s);h+='<span'+cellCls(blocks,s).replace('class="','class="')+(t?' title="'+esc(t)+'"':'')+'>'+d+'</span>'}
  return h+'</div></div>';
}
function nextYm(ym,k){const [y,m]=ym.split('-').map(Number),d=new Date(y,m-1+k,1);return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')}
const addD=(s,n)=>iso(K.addDays(new Date(s+'T12:00'),n));
function allUnits(){const o=[];SV().acc.forEach(r=>r.units.forEach((u,i)=>o.push({r,u,i,key:r.id+'--'+u.id})));return o}
function legend(){return '<p class="sv-leg">'+SRCS.map(k=>'<span><i class="b-'+k+'"></i>'+SRC[k]+'</span>').join('')+'<span><i class="c-conf"></i>Deux origines en même temps</span></p>'}
function overview(){
  const today=iso(new Date()),st=addD(today,A.cal.ov||0),N=28,units=allUnits();
  let days=[];for(let i=0;i<N;i++)days.push(addD(st,i));
  const alerts=[];
  const rows=units.map(({r,u,i,key})=>{
    const c=calOf(key),cf=conflictsOf(c.blocks,today);
    if(cf.length)alerts.push('<li><b>'+esc(r.name)+' · '+esc(u.n||('Appartement '+(i+1)))+'</b> : deux origines sur '+frd(cf[0].a)+' → '+frd(cf[0].b)+' ('+esc(SRC[cf[0].x])+' et '+esc(SRC[cf[0].y])+'). Risque de double réservation.</li>');
    SRCS.slice(0,3).forEach(s=>{const x=c.sync[s];if(c.urls[s]&&x&&!x.ok)alerts.push('<li><b>'+esc(r.name)+' · '+esc(u.n||('Appartement '+(i+1)))+'</b> : le lien '+esc(SRC[s])+' ne se lit pas ('+esc(x.err||'erreur')+').</li>')});
    return '<button type="button" class="sv-ovr'+(key===calKey()?' on':'')+'" data-act="cal-pick" data-acc="'+esc(r.id)+'" data-unit="'+esc(u.id)+'"><span class="sv-ovn"><b>'+esc(r.name)+'</b> · '+esc(u.n||('Appartement '+(i+1)))+'</span><span class="sv-strip">'+days.map(s=>'<i'+cellCls(c.blocks,s)+(cellTip(c.blocks,s)?' title="'+esc(frd(s)+' : '+cellTip(c.blocks,s))+'"':'')+'></i>').join('')+'</span></button>';
  }).join('');
  const head='<span class="sv-strip sv-strip-h">'+days.map((s,i)=>'<i>'+(i%7===0||s.endsWith('-01')?+s.slice(8):'')+'</i>').join('')+'</span>';
  return '<section class="sv-sec"><h3>Vue d\'ensemble · '+N+' jours</h3>'+
    (alerts.length?'<div class="sv-alert"><b>À vérifier</b><ul>'+alerts.join('')+'</ul></div>':'')+
    '<div class="sv-calnav"><button type="button" data-act="ov-prev" aria-label="Avant">‹</button><span class="sv-hint">À partir du '+frd(st)+'</span><button type="button" data-act="ov-next" aria-label="Après">›</button></div>'+
    '<div class="sv-ov"><div class="sv-ovr sv-ovh"><span class="sv-ovn"></span>'+head+'</div>'+rows+'</div>'+legend()+'<p class="sv-hint">Touchez un appartement pour ouvrir son calendrier détaillé.</p></section>';
}
function platCard(src,c,link){
  const P=PLAT[src],st=linkState(src,c),sy=c.sync[src]||{},cnt=c.blocks.filter(b=>b.src===src).length;
  return '<div class="sv-plat sv-plat-'+st.k+'"><div class="sv-plat-h"><span class="sv-logo" style="background:'+P.c+'">'+P.g+'</span><b>'+P.n+'</b><span class="sv-badge '+st.k+'">'+(st.k==='ok'?'✓ ':st.k==='ko'?'⚠ ':'')+esc(st.t)+'</span></div>'+
   '<div class="sv-plat-s"><b>1 · Recevoir de '+P.n+'</b><p class="sv-hint">Collez le lien iCal de CET appartement, tel que '+P.n+' le donne (« Exporter le calendrier »).</p>'+
   '<input id="cu-'+src+'" inputmode="url" placeholder="'+esc(P.ph)+'" value="'+esc(c.urls[src])+'" aria-label="Lien iCal '+P.n+'">'+
   (st.k==='ok'?'<p class="sv-sync ok">'+cnt+(cnt>1?' périodes occupées reçues':' période occupée reçue')+(sy.file?' (fichier)':'')+'. Relu automatiquement toutes les 15 min.</p>':'')+
   (st.k==='ko'?'<p class="sv-sync ko">'+esc(sy.err||'Lecture impossible')+'. '+(cnt?'Les '+cnt+' période(s) déjà reçues sont conservées.':'')+'</p>':'')+
   '<div class="sv-row"><button type="button" class="sv-btn" data-act="cal-urls" data-src="'+src+'">'+(c.urls[src]?'Enregistrer et relire':'Lier ce lien')+'</button>'+(c.urls[src]?'<button type="button" class="sv-btn ghost" data-act="cal-sync">Relire maintenant</button><button type="button" class="sv-btn ghost" data-act="cal-unlink" data-src="'+src+'">Délier</button>':'')+'</div></div>'+
   '<div class="sv-plat-s"><b>2 · Envoyer à '+P.n+'</b><p class="sv-hint">Collez ce lien dans « Importer un calendrier » chez '+P.n+'. Il envoie tout sauf ce que '+P.n+' connaît déjà.</p>'+
   '<div class="sv-copy"><input readonly value="'+esc(link)+'" onfocus="this.select()" aria-label="Lien à donner à '+P.n+'"><button type="button" class="sv-btn ghost" data-act="copy" data-v="'+esc(link)+'">Copier</button></div></div></div>';
}
function calView(){
  const accs=SV().acc.filter(r=>r.units.length);
  if(!accs.length)return '<div class="sv-head"><h2>Calendriers</h2></div><p class="sv-empty">Ajoutez d\'abord un logement.</p>';
  let r=accs.find(x=>x.id===A.cal.acc)||accs[0];A.cal.acc=r.id;
  let u=r.units.find(x=>x.id===A.cal.unit)||r.units[0];A.cal.unit=u.id;
  if(!A.cal.m)A.cal.m=iso(new Date()).slice(0,7);
  const c=calDoc(),bl=c.blocks.map((b,i)=>({...b,i})).sort((x,y)=>x.a<y.a?-1:1),today=iso(new Date());
  const tok=((window.SVBOOT||{}).ical||{})[r.id+'--'+u.id]||'',link=pf=>tok?location.origin+'/ical/'+r.id+'-'+u.id+'.ics?t='+tok+(pf?'&for='+pf:''):'Enregistrez d\'abord le logement : le lien apparaîtra ici.';
  const cron=(window.SVBOOT||{}).cron||'';
  const dotL={ok:'lié',ko:'erreur',wait:'à lire',off:'non lié'};
  return '<div class="sv-head"><h2>Calendriers</h2></div>'+
  '<section class="sv-sec"><h3>1. Choisissez la résidence</h3><div class="sv-chips">'+accs.map(x=>'<button type="button" class="sv-chip'+(x===r?' on':'')+'" data-act="cal-res" data-acc="'+esc(x.id)+'">'+esc(x.name)+'</button>').join('')+'</div>'+
   '<h3>2. Choisissez l\'appartement</h3><div class="sv-chips">'+r.units.map((x,i)=>'<button type="button" class="sv-chip sv-unit'+(x===u?' on':'')+'" data-act="cal-pick" data-acc="'+esc(r.id)+'" data-unit="'+esc(x.id)+'"><i class="sv-dot d-'+unitDot(r.id+'--'+x.id)+'"></i>'+(i+1)+'. '+esc(x.n||'Appartement')+'<small>'+dotL[unitDot(r.id+'--'+x.id)]+'</small></button>').join('')+'</div></section>'+
  '<section class="sv-sec sv-unitbox"><h3>'+esc(r.name)+' · '+esc(u.n||'Appartement')+'</h3><p class="sv-hint">Calendrier de cet appartement seulement. Chaque appartement a ses propres liens.</p>'+
   platCard('airbnb',c,link('airbnb'))+platCard('booking',c,link('booking'))+platCard('autre',c,link('autre'))+
   '<details class="sv-more"><summary>Plan B : importer un fichier .ics</summary><div class="sv-2"><label class="sv-f"><span>Le fichier vient de</span><select id="cs-src"><option value="airbnb">Airbnb</option><option value="booking">Booking.com</option><option value="autre">Autre plateforme</option></select></label>'+
   '<label class="sv-btn ghost file"><input type="file" accept=".ics,text/calendar" data-ics>Importer un fichier .ics</label></div></details>'+
   '<p class="sv-hint">Les liens « Envoyer » contiennent une clé secrète : ne les publiez pas.</p></section>'+
  '<section class="sv-sec"><h3>Dates de cet appartement</h3><div class="sv-calnav"><button type="button" data-act="cal-prev" aria-label="Mois précédent">‹</button><button type="button" data-act="cal-next" aria-label="Mois suivant">›</button></div>'+
   '<div class="sv-cal">'+month(A.cal.m,c.blocks)+month(nextYm(A.cal.m,1),c.blocks)+month(nextYm(A.cal.m,2),c.blocks)+'</div>'+legend()+'</section>'+
  '<section class="sv-sec"><h3>Bloquer des dates à la main</h3><div class="sv-3"><label class="sv-f"><span>Arrivée</span><input type="date" id="cb-a" min="'+today+'"></label><label class="sv-f"><span>Départ</span><input type="date" id="cb-b" min="'+today+'"></label><label class="sv-f"><span>Note (facultatif)</span><input id="cb-t" placeholder="Travaux, famille…"></label></div>'+
   '<button type="button" class="sv-btn" data-act="cal-add">Bloquer ces dates</button></section>'+
  '<section class="sv-sec"><h3>Dates occupées ('+bl.length+')</h3>'+(bl.length?'<ul class="sv-blocks">'+bl.map(b=>'<li><span class="dot b-'+esc(b.src)+'"></span><div><b>'+frd(b.a)+' → '+frd(b.b)+'</b><span>'+esc(srcN(b))+(b.x?' · '+esc(b.x):'')+(b.t&&b.src!=='airbnb'&&b.src!=='booking'?' · '+esc(b.t):'')+'</span></div>'+(b.src==='manuel'||b.src==='site'?'<button type="button" class="sv-txt x" data-act="cal-del" data-i="'+b.i+'">Retirer</button>':'<span class="sv-hint">à modifier sur la plateforme</span>')+'</li>').join('')+'</ul>':'<p class="sv-empty">Aucune date occupée pour cet appartement.</p>')+'</section>'+
  overview()+
  (cron?'<section class="sv-sec"><h3>Lecture automatique (technique)</h3><p class="sv-hint">Pour une lecture garantie toutes les 15 minutes même sans visite, ajoutez dans Hostinger (Avancé › Tâches Cron, toutes les 15 minutes) cette commande :</p><label class="sv-f"><input readonly value="'+esc('wget -q -O /dev/null "'+cron+'"')+'" onfocus="this.select()"></label></section>':'');
}
async function calApi(path,body){
  try{const r=await S.api('POST','/api/ical/'+path,{key:calKey(),...body});if(r.doc)S.setCal(calKey(),r.doc);draw();return r}
  catch(er){toast('L\'opération a échoué. Rechargez la page et réessayez.');return null}
}

/* ---------- drawing ---------- */
/* carte des villes (MapLibre + OpenFreeMap, copie locale dans /assets/maplibre) : un point par ville, vert si elle a ses propres réglages */
let mlib=null;
function loadMap(){if(window.maplibregl)return Promise.resolve(window.maplibregl);if(mlib)return mlib;
  return mlib=new Promise((ok,ko)=>{const l=document.createElement('link');l.rel='stylesheet';l.href='/assets/maplibre/maplibre-gl.css';document.head.appendChild(l);
    const sc=document.createElement('script');sc.src='/assets/maplibre/maplibre-gl.js';sc.onload=()=>ok(window.maplibregl);sc.onerror=ko;document.head.appendChild(sc)})}
function cityMap(){
  const box=document.getElementById('sv-citymap');if(!box||!A.ed)return;
  loadMap().then(gl=>{
    if(!box.isConnected)return;
    const rows=A.ed.d.cities,set=r=>String(r.rate??'')!==''||String(r.short??'')!==''||String(r.lead_city??'')!==''||String(r.lead_out??'')!=='';
    let map;try{map=new gl.Map({container:box,style:'https://tiles.openfreemap.org/styles/positron',bounds:[[-17.2,21.5],[-1,36]],fitBoundsOptions:{padding:20},attributionControl:{compact:true}})}catch(e){box.innerHTML='<p class="sv-hint">Carte indisponible sur cet appareil.</p>';return}
    map.addControl(new gl.NavigationControl({showCompass:false}),'top-right');
    rows.forEach((r,i)=>{if(r.lat==null)return;
      const b=document.createElement('button');b.type='button';b.className='sv-pin'+(set(r)?' on':'');b.title=r.city;b.setAttribute('aria-label',r.city);b.dataset.pin=i;
      b.addEventListener('click',()=>{const row=root.querySelector('[data-city="'+i+'"]');if(row){row.scrollIntoView({block:'center',behavior:'smooth'});row.classList.add('hl');setTimeout(()=>row.classList.remove('hl'),1600);const f=row.querySelector('input');f&&f.focus({preventScroll:true})}});
      new gl.Marker({element:b}).setLngLat([r.lng,r.lat]).addTo(map)});
  }).catch(e=>{console.error('citymap',e&&e.message);box.innerHTML='<p class="sv-hint">Carte indisponible : le tableau reste utilisable.</p>'});
}
function draw(){
  if(!A.open)return;
  if(!A.in){root.innerHTML=login();return}
  if(A.tab==='site'&&!A.ed)A.ed={kind:'site',id:'main',d:clone(SV().site),before:clone(SV().site)};
  root.classList.toggle('ro',!canStore());
  const y=scrollY,old=root.querySelector('.sv-tabs'),tx=old?old.scrollLeft:0,view=A.tab+(A.ed?'/'+A.ed.kind+'/'+(A.ed.id||'new'):''),fresh=draw.view!==view;draw.view=view;
  root.innerHTML=
   '<nav class="sv-tabs" aria-label="Sections">'+[['acc','Logements'],['exc','Excursions'],['fleet','Transferts'],['cal','Calendriers'],['px','Prix & saisons'],['dp','Disponibilité'],['crew','Page Équipe'],['rev','Avis'],['txt','Textes'],['site','Réglages']].filter(t=>GST?(['acc','exc','cal','px','dp'].includes(t[0])||(t[0]==='fleet'&&PXR.includes('trf'))):(!RCP||['acc','cal','px','dp'].includes(t[0]))).map(t=>'<button data-tab="'+t[0]+'"'+(A.tab===t[0]?' class="on" aria-current="page"':'')+'>'+t[1]+'</button>').join('')+'</nav>'+
   '<div class="sv-body'+((A.tab==='px'||A.tab==='dp')&&!A.ed?' wide':'')+(fresh?' in':'')+'">'+banner()+(A.ed?edBar()+editor():A.tab==='cal'?calView():A.tab==='px'?PXV.view():A.tab==='dp'?DSP.view():A.tab==='txt'?TX.view():A.tab==='rev'?REV.view():list(A.tab))+'</div><div class="sv-toast" role="status" hidden></div><div class="sv-dlg" hidden></div>';
  if(A.ed&&A.ed.snap==null)A.ed.snap=JSON.stringify(A.ed.d);
  const tabs=root.querySelector('.sv-tabs'),on=tabs.querySelector('.on');tabs.scrollLeft=tx;   // l'onglet actif reste visible sur téléphone
  if(fresh&&on&&tabs.scrollWidth>tabs.clientWidth)tabs.scrollTo({left:on.offsetLeft-(tabs.clientWidth-on.offsetWidth)/2,behavior:old?'smooth':'auto'});
  if(A.tab==='txt'&&!A.ed)TX.paint(root);
  if(A.ed&&A.ed.kind==='tarif'&&A.ed.id==='conf')cityMap();
  if(A.tab==='px'&&!A.ed)PXV.after();
  if(A.tab==='rev'&&!A.ed)REV.paint(root);
  scrollTo(0,y);
}
window.Admin={open(){A.open=true;root.hidden=false;draw()},close(){A.open=false;root.hidden=true;root.innerHTML=''}};
addEventListener('sv:data',()=>{if(A.still)return;if(A.open&&A.in&&(!A.ed||!root.querySelector('#sv-form')))draw();else if(A.open&&A.in){const b=root.querySelector('.sv-ban'),n=banner();if(b&&!n)b.remove()}});

/* ---------- saving ---------- */
function refsOf(kind,d){return kind==='acc'?[d.cover,...d.units.flatMap(u=>u.ph)]:kind==='exc'?d.ph:kind==='crew'?[d.ph]:kind==='fleet'?[]:[d.hero,d.logo,d.greet,...(d.slides||[])]}
async function cleanup(kind,before){
  if(!before)return;const used=S.usedRefs();
  for(const p of new Set(refsOf(kind,before)))if(p&&String(p).startsWith('a:')&&!used.has(p))await S.dropAsset(p);
}
async function save(){
  const e=A.ed,d=e.d,L=SV()[e.kind]||[];let data,id=e.id;
  const need=(v,t)=>{if(!String(v||'').trim()){toast(t);return false}return true};
  const o=e.id?(d.o??0):L.reduce((m,x)=>Math.max(m,x.o??0),-1)+1;
  if(e.kind==='acc'){
    if(!need(d.name,'Donnez un nom à la résidence.'))return;
    if(!d.units.length){toast('Ajoutez au moins un appartement.');return}
    if(String(d.about||'').trim().length>320){toast('La présentation est trop longue : 320 caractères au maximum. Deux phrases suffisent.');return}
    if(d.units.some(u=>!String(u.n||'').trim())){toast('Chaque appartement a besoin d\'un nom.');return}
    const all=d.units.flatMap(u=>u.ph);
    data={o,...(d.nocode!==undefined?{nocode:!!d.nocode}:{}),name:d.name.trim(),loc:(d.loc||'').trim(),about:(d.about||'').trim(),cover:all.includes(d.cover)?d.cover:all[0]||'',units:d.units.map(u=>({id:u.id,n:u.n.trim(),p:+u.p||0,b:(u.b||'').trim(),...((u.about||'').trim()?{about:u.about.trim().slice(0,220)}:{}),...((u.loc||'').trim()?{loc:u.loc.trim().slice(0,90)}:{}),...(u.geo&&inMA(+u.geo.lat,+u.geo.lng)?{geo:{lat:+(+u.geo.lat).toFixed(6),lng:+(+u.geo.lng).toFixed(6),url:String(u.geo.url||'').slice(0,300)}}:{}),...(+u.lead?{lead:+u.lead}:+u.cut&&+u.cut<24?{cut:+u.cut}:{}),...(u.from?{from:u.from}:{}),...(+u.ahead?{ahead:+u.ahead}:{}),ph:u.ph}))};
    if(d.geo&&inMA(+d.geo.lat,+d.geo.lng))data.geo={lat:+(+d.geo.lat).toFixed(6),lng:+(+d.geo.lng).toFixed(6),url:String(d.geo.url||'').slice(0,300)};
    id=id||freeId('acc',d.name);
  }else if(e.kind==='exc'){
    if(!need(d.n,'Donnez un nom à l\'excursion.'))return;
    const pr=d.promo||{},pct=+pr.pct||0,dt=v=>String(v||'').trim(),okd=v=>!v||/^\d{4}-\d{2}-\d{2}$/.test(v);
    if(pr.on){
      if(!(pct>=1&&pct<=90)){toast('La réduction doit être entre 1 et 90 %.');return}
      if(!okd(dt(pr.from))||!okd(dt(pr.to))){toast('Dates de promotion : AAAA-MM-JJ (par exemple 2026-12-31).');return}
    }
    if(String(d.s||'').trim().length>150){toast('La présentation courte est trop longue : 150 caractères au maximum. Le reste va dans « Description ».');return}
    if((d.prog||[]).some(p=>String(p[1]||'').trim().length>90)){toast('Une étape du programme est trop longue : 90 caractères au maximum, une ligne par étape.');return}
    if(String(d.more||'').trim().length>420){toast('La description est trop longue : 420 caractères au maximum.');return}
    const mx=Math.round(+d.max||0),mn=Math.round(+d.min||0);
    const so=d.soldout?{soldout:true}:{};
    const old=(((SV().exc||[]).find(x=>x.id===e.id)||{}).slots)||[];
    const sl=slotTxt(d.slots).split('\n').map(x=>x.trim()).filter(Boolean).slice(0,4).map((t,i)=>[(old.find(x=>x[1]===t)||[])[0]||'h'+(i+1),t]);
    const fx=String(d.pe??'').trim()!==''&&+d.pe>=0;
    if(fx&&!(Math.round(+d.pn)>=1)){toast('Indiquez combien de personnes sont incluses dans le prix privé.');return}
    data={o,t:d.t==='att'?'att':'exc',...(fx?{pn:Math.min(20,Math.round(+d.pn)),pe:Math.round(+d.pe)}:{}),...(d.nocode!==undefined?{nocode:!!d.nocode}:{}),...so,...(d.special?{special:true}:{}),...(mx>=1&&mx<20?{max:mx}:{}),...(+d.g>0&&Math.round(+d.pmin)>=1?{pmin:Math.min(30,Math.round(+d.pmin))}:{}),...(+d.g>0&&Math.round(+d.pmax)>=1?{pmax:Math.min(30,Math.round(+d.pmax))}:{}),...(Math.round(+d.cap)>=1?{cap:Math.min(500,Math.round(+d.cap))}:{}),...(mn>=2?{min:Math.min(mn,mx>=1?mx:20)}:{}),...(+d.g>0?{g:Math.round(+d.g)}:{}),...(dt(d.w)?{w:dt(d.w)}:{}),...(d.pick==='geo'?{pick:'geo'}:{}),...(sl.length?{slots:sl}:{}),
      ...(pr.on||pct?{promo:{on:!!pr.on,pct,label:dt(pr.label),from:dt(pr.from),to:dt(pr.to)}}:{}),
      n:d.n.trim(),d:(d.d||'').trim(),p:+d.p||0,s:(d.s||'').trim(),...((d.more||'').trim()?{more:d.more.trim()}:{}),inc:(d.inc||'').trim(),...((d.ninc||'').trim()?{ninc:d.ninc.trim()}:{}),...['hl','take','know','geo','meet','mgeo','nope','ban'].reduce((a,k)=>(String(d[k]||'').trim()?{...a,[k]:String(d[k]).trim().slice(0,k==='geo'||k==='mgeo'?40:600)}:a),{}),ph:d.ph,prog:d.prog.filter(p=>(p[0]||p[1]||'').trim()).map(p=>[String(p[0]||'').trim(),String(p[1]||'').trim()])};
    id=id||freeId('exc',d.n);
  }else if(e.kind==='tarif'){
    if(e.id==='conf'){
      const nn=(v,df,lo,hi)=>{const x=parseFloat(String(v).replace(',','.'));return isFinite(x)?Math.max(lo,Math.min(hi,x)):df};
    const rate=nn(d.rate,7.7,0,1000);if(!(rate>0)){toast('Le prix par km doit être supérieur à 0.');return}
    data={rate,short_on:d.short_on==='off'?'off':'on',short_km:nn(d.short_km,5,1,50),short_price:Math.round(nn(d.short_price,50,1,100000)),cities:(d.cities||[]).filter(r=>String(r.rate??'')!==''||String(r.short??'')!==''||String(r.lead_city??'')!==''||String(r.lead_out??'')!=='').map(r=>({city:r.city,short:String(r.short??'')===''?'':Math.round(nn(r.short,50,1,100000)),rate:String(r.rate??'')===''?'':nn(r.rate,0,0,1000),lead_city:String(r.lead_city??'')===''?'':Math.round(nn(r.lead_city,30,0,10080)),lead_out:String(r.lead_out??'')===''?'':Math.round(nn(r.lead_out,60,0,10080))})),lead_air:Math.round(nn(d.lead_air,30,0,10080)),lead_city:Math.round(nn(d.lead_city,30,0,10080)),lead_out:Math.round(nn(d.lead_out,60,0,10080)),out_km:Math.round(nn(d.out_km,10,1,500)),
      pairs:(d.pairs||[]).map(p=>({a:String(p.a||'').trim(),b:String(p.b||'').trim(),km:Math.round(nn(p.km,0,0,5000))})).filter(p=>p.a&&p.b&&p.km>0),special:(d.special||[]).map(r=>{const e=(k,nm)=>{const m=/^([cpg]):(.+)$/.exec(k||'');return m?(m[1]==='g'?{t:'gid',v:m[2],n:nm||gname(m[2])}:{t:m[1]==='p'?'place':'city',v:m[2]}):null};return {from:e(r.fk,r.fn),to:e(r.tk,r.tn),price:Math.round(nn(r.price,0,0,99999)),...(r.pv&&typeof r.pv==='object'?{pv:r.pv,...(r.tmp?{tmp:r.tmp}:{})}:{}),both:String(r.both)!=='0'&&r.both!==false,on:String(r.on)!=='0'&&r.on!==false}}).filter(r=>r.from&&r.to&&r.price>0),places:d.places==='google'?'google':'',mult:Object.fromEntries(Object.entries(d.mult||{}).map(([k,v])=>[k,nn(v,0,0,20)]).filter(x=>x[1]>0))};
    }else{
      const bands=d.bands.map(b=>({km:Math.round(+b.km)||0,p:Object.fromEntries(Object.entries(b.p||{}).map(([k,v])=>[k,+v||0]).filter(x=>x[1]>0))})).filter(b=>b.km>0).sort((x,y)=>x.km-y.km);
      if(!bands.length){toast('Ajoutez au moins une tranche avec ses kilomètres.');return}
      data={bands};
    }
  }else if(e.kind==='crew'){
    if(!need(d.fn,'Indiquez le prénom.')||!need(d.ln,'Indiquez le nom.'))return;
    const age=String(d.age??'').trim();
    if(age&&!(/^\d+$/.test(age)&&+age>=18&&+age<=90)){toast('L\'âge doit être entre 18 et 90 ans. Laissez vide pour ne pas l\'afficher.');return}
    data={o,fn:d.fn.trim().slice(0,40),ln:d.ln.trim().slice(0,40),...(age?{age:+age}:{}),l:CWL.map(x=>x[0]).filter(k=>d.lg[k]),...(d.lv?{lv:d.lv}:{}),ph:d.ph||'',...(d.off?{off:true}:{})};id=id||freeId('crew',d.fn);
  }else if(e.kind==='fleet'){
    if(!need(d.n,'Donnez un nom au véhicule.'))return;
    if(!(+d.seats>0)){toast('Indiquez le nombre de places.');return}
    data={o,n:d.n.trim(),u:(d.u||'').trim(),seats:Math.round(+d.seats),bags:Math.round(+d.bags)||Math.round(+d.seats),...(Math.round(+d.min)>=2?{min:Math.min(Math.round(+d.min),Math.round(+d.seats))}:{})};id=id||freeId('fleet',d.n);
  }else{
    if(!need(d.tel1,'Le téléphone principal est nécessaire.'))return;
    const cg=(d.cgv||'').trim();
    data={tel1:d.tel1.trim(),tel2:(d.tel2||'').trim(),wa:(d.wa||'').trim(),mail:(d.mail||'').trim(),addr:(d.addr||'').trim(),h1:(d.h1||'').trim(),sub:(d.sub||'').trim(),hero:d.hero||'',logo:/^p:[a-f0-9]{20}$/.test(d.logo||'')?d.logo:'',greet:d.greet||'',greetPos:(g=>g&&[g.x,g.y,g.w,g.h].every(v=>v!==''&&v!=null&&isFinite(+v))&&+g.w>0&&+g.h>0?{x:+g.x,y:+g.y,w:+g.w,h:+g.h}:null)(d.greetPos),heroStyle:/^[abc]$/.test(d.heroStyle||'')?d.heroStyle:'a',slides:(d.slides||[]).filter(Boolean),raison:(d.raison||'').trim(),rc:(d.rc||'').trim(),ice:(d.ice||'').trim(),licence:(d.licence||'').trim(),cndp:(d.cndp||'').trim(),cgv:cg===Legal.DEF.trim()?'':cg};
    if(SV().site.seeded)data.seeded=true;
  }
  if(A.saving)return;A.saving=true;
  const bt=root.querySelector('.sv-save .sv-btn:not(.ghost)');if(bt){bt.disabled=true;bt.classList.add('load')}
  const bak=clone(SV()[e.kind]??null),ok=await S.save(e.kind,id,data);A.saving=false;
  if(!ok){   // la fiche reste ouverte avec ses changements ; la liste reprend l'état du serveur
    if(Array.isArray(bak))SV()[e.kind].splice(0,1e9,...bak);else if(bak)SV()[e.kind]=bak;
    if(bt){bt.disabled=false;bt.classList.remove('load')}toast('Échec de l\'enregistrement. Vos changements sont toujours là : réessayez.');return}
  A.ed=null;await cleanup(e.kind,e.before);
  draw();if(e.kind!=='site')scrollTo(0,0);saved(true);
}
/* réordonner : chaque ligne glisse de son ancienne place à la nouvelle */
function glide(change){
  const at=()=>new Map([...root.querySelectorAll('[data-row]')].map(e=>[e.dataset.row,e])),was=new Map([...at()].map(([k,e])=>[k,e.getBoundingClientRect().top]));
  change();if(matchMedia('(prefers-reduced-motion:reduce)').matches)return;
  at().forEach((e,k)=>{const d=(was.get(k)??NaN)-e.getBoundingClientRect().top;if(d)e.animate([{transform:'translateY('+d+'px)'},{transform:'none'}],{duration:260,easing:'cubic-bezier(.2,.8,.2,1)'})})}
async function move(kind,id,dir){
  const L=SV()[kind],i=L.findIndex(x=>x.id===id),j=i+dir;if(i<0||j<0||j>=L.length||A.still)return;A.still=true;   // l'écran est déjà à jour : pas de nouveau dessin pendant l'envoi
  L.forEach((x,k)=>x._n=k);[L[i]._n,L[j]._n]=[L[j]._n,L[i]._n];
  const ch=L.filter(x=>x.o!==x._n);ch.forEach(x=>x.o=x._n);L.forEach(x=>delete x._n);L.sort((a,b)=>a.o-b.o);glide(()=>{draw();const b=[...root.querySelectorAll('[data-act='+(dir<0?'up':'down')+']')].find(x=>x.dataset.id===id);if(b&&!b.disabled)b.focus({preventScroll:true})});
  let ok=canStore();for(const x of ch){const d=clone(x);delete d.id;ok=await S.save(kind,x.id,d)&&ok}setTimeout(()=>A.still=false,60);   /* le document entier : le serveur remplace, un {o} seul effaçait le reste */
  if(!ok)saved(false);
}
async function upload(files,done,o){
  const e=A.ed;A.busy+=files.length;draw();let bad='';
  for(const f of files){
    try{const ref=await S.upload(f,o);if(A.ed===e)done(ref)}
    catch(er){bad=er&&er.code==='not_granted'?'L\'ajout de photos se fait depuis le compte propriétaire du site.':er&&er.code==='quota_or_state'?'L\'espace photos est plein. Supprimez des photos inutilisées.':'Une photo n\'a pas pu être envoyée. Réessayez.'}
    A.busy--;if(A.ed===e)draw();
  }
  if(bad)toast(bad);
}

/* ---------- events ---------- */
root.addEventListener('submit',e=>{
  e.preventDefault();
  if(e.target.id==='sv-login'){
    const u=root.querySelector('#sv-u').value.trim().toLowerCase(),p=root.querySelector('#sv-p').value;
    if(hash(u+':'+p)===KEY){A.in=true;A.err='';try{sessionStorage.setItem('sv-adm','1')}catch(x){}}else A.err='Utilisateur ou mot de passe incorrect.';
    draw();
  }else if(e.target.id==='sv-form'&&!A.busy)save();
});
root.addEventListener('input',e=>{
  if(e.target.dataset.act==='promos-sw'&&A.ed){const ed=A.ed,on=e.target.checked;ed.d.nocode=!on;const sm=e.target.closest('.ch-sw').querySelector('small');if(sm)sm.textContent=on?'Activées : codes promo et promotion fixe possibles.':'Désactivées : ni code promo ni promotion fixe sur cette fiche.';
    if(ed.id){const cur=(SV()[ed.kind]||[]).find(x=>x.id===ed.id);if(cur){const dd=clone(cur);dd.nocode=!on;S.save(ed.kind,ed.id,dd).then(ok=>{if(ok)toast(on?'Promotions activées. Le site est à jour.':'Promotions désactivées. Le site est à jour.');else{e.target.checked=!on;ed.d.nocode=on;saved(false)}})}}
    return}
  if(e.target.id==='lx-q'&&A.lx){A.lx.q=e.target.value;luxSearch();return}
  const tp=e.target.dataset.tp;if(tp){A.tbd=A.tbd||{};A.tbd[tp]=e.target.value;const sv=root.querySelector('.tr-save');if(sv)sv.hidden=false;return}
  const q=e.target.dataset.spq;if(q&&A.ed){A.spQ[q]=e.target.value;const u=root.querySelector('#spr-'+q);if(u)u.innerHTML=spRes(+q.slice(0,-1),q.slice(-1));spGoogle(q);return}
  const b=e.target.dataset.b;if(!b||!A.ed)return;
  const cn=root.querySelector('[data-cnt="'+b+'"]');if(cn){const n=e.target.value.trim().length;cn.textContent=n+' / '+cn.dataset.max;cn.classList.toggle('over',n>+cn.dataset.max)}
  const t=e.target;setP(A.ed.d,b,t.type==='checkbox'?(t.checked?t.dataset.on:t.dataset.off):t.dataset.num?t.value.replace(',','.'):t.value);
});
root.addEventListener('toggle',e=>{const u=e.target.dataset&&e.target.dataset.unit;if(u&&A.ed&&A.ed.open)A.ed.open[e.target.open?'add':'delete'](u)},true);
addEventListener('beforeunload',e=>{if(dirty())e.preventDefault()});
root.addEventListener('change',async e=>{
  const t=e.target;
  if(t.dataset.up!=null&&A.ed){const arr=A.ed.lists[+t.dataset.up],d=A.ed.d;upload([...t.files],ref=>{arr.push(ref);if('cover' in d&&!d.cover)d.cover=ref});return}
  if(t.dataset.up1&&A.ed){const d=A.ed.d,k=t.dataset.up1;upload([...t.files].slice(0,1),ref=>{d[k]=ref},k==='logo'?{png:true}:undefined);return}
  if(t.dataset.cv!=null||t.dataset.cvm!=null){
    const x=cvConf(),v=parseFloat(String(t.value).replace(',','.')),lim={b:[0,2000],c:[0,200],e:[.3,1.2],a:[0,1000],min:[0,5000],amin:[0,5000]};
    if(t.dataset.cv!=null){const k=t.dataset.cv,l=lim[k];if(!isFinite(v)||v<l[0]||v>l[1]){toast('Valeur entre '+String(l[0]).replace('.',',')+' et '+String(l[1]).replace('.',',')+'.');draw();return}x[k]=['min','amin'].includes(k)?Math.round(v):v}
    else{if(!isFinite(v)||v<.5||v>10){toast('Coefficient entre 0,5 et 10.');draw();return}x.m[t.dataset.cvm]=v}
    await cvSave(x);return}
  if(t.dataset.lxp!=null){const x=lux(),v=Math.round(+String(t.value).replace(',','.'));
    if(t.dataset.lxp==='g'){if(!(v>0&&v<100000)){toast('Indiquez un montant.');draw();return}if(v===x.price)return;x.price=v}
    else{const h=x.list[+t.dataset.lxp];if(!h)return;if(v>0&&v<100000)h.price=v;else delete h.price}
    await luxSave(x);return}
  if(t.id==='cal-acc'){A.cal.acc=t.value;A.cal.unit='';draw();return}
  if(t.id==='cal-unit'){A.cal.unit=t.value;draw();return}
  if(t.dataset.ics!=null&&t.files[0]){
    const src=root.querySelector('#cs-src').value,text=await t.files[0].text();
    if(!/BEGIN:VCALENDAR/.test(text)){toast('Ce fichier n\'est pas un calendrier .ics.');return}
    const r=await calApi('import',{src,text});if(r&&r.ok)toast(r.n+(r.n>1?' périodes importées':' période importée')+' depuis '+SRC[src]+'.');
  }
});
root.addEventListener('click',async e=>{
  const tab=e.target.closest('[data-tab]');
  if(tab){if(!(await leave()))return;A.ed=null;A.tab=tab.dataset.tab;draw();scrollTo(0,0);return}
  const pa=e.target.closest('[data-pa]');
  if(pa&&A.ed){const arr=A.ed.lists[+pa.dataset.l],i=+pa.dataset.i,k=pa.dataset.pa,d=A.ed.d;
    if(k==='left'&&i>0)[arr[i-1],arr[i]]=[arr[i],arr[i-1]];
    else if(k==='right'&&i<arr.length-1)[arr[i+1],arr[i]]=[arr[i],arr[i+1]];
    else if(k==='cover')d.cover=arr[i];
    else if(k==='del'){const p=arr.splice(i,1)[0];if(d.cover===p)d.cover=''}
    draw();return}
  const b=e.target.closest('[data-act]');if(!b)return;
  const act=b.dataset.act,id=b.dataset.id,kind=A.tab,i=+b.dataset.i;
  if(act==='logout'){A.in=false;A.ed=null;try{sessionStorage.removeItem('sv-adm')}catch(x){}draw()}
  else if(act==='new'){
    const d=kind==='acc'?{name:'',loc:'',about:'',cover:'',units:[{id:'u'+Date.now().toString(36),n:'',p:'',b:'',ph:[]}]}:kind==='exc'?{t:'exc',n:'',d:'',p:'',s:'',inc:'',ph:[],prog:[['','']]}:kind==='crew'?{fn:'',ln:'',age:'',l:[],lv:'',ph:'',off:''}:{n:'',u:'',seats:'',bags:''};
    A.ed={kind,id:null,d,before:null};draw();scrollTo(0,0)}
  else if(act==='edit'){const x=SV()[kind].find(x=>x.id===id);if(x){const d=clone(x);delete d.id;delete d.from;A.ed={kind,id,d,before:clone(d)};draw();scrollTo(0,0)}}
  else if(act==='del'){const x=SV()[kind].find(x=>x.id===id);if(x&&await ask(META[kind].del,'Mettre à la corbeille')){const before=clone(x);const ok=await S.remove(kind,id);if(ok){A.ed=null;await cleanup(kind,before)}draw();scrollTo(0,0);toast(ok?'Dans la corbeille. Vous pouvez la restaurer à tout moment.':'Échec de la suppression. Rechargez la page et réessayez.')}}
  else if(act==='up')move(kind,id,-1);
  else if(act==='down')move(kind,id,1);
  else if(act==='cancel'){if(!(await leave()))return;A.ed=null;draw();scrollTo(0,0)}
  else if(act==='tarif'){const x=id==='conf'?tconf():(SV().tarif||[]).find(y=>y.id===id)||{bands:[]};const d=clone(x);delete d.id;delete d.o;delete d.fixed;delete d.extra;if(id==='conf'){d.pairs=(d.pairs||[]).map(p=>({...p}));d.special=(d.special||[]).map(r=>({...r,fn:(r.from&&r.from.n)||'',tn:(r.to&&r.to.n)||'',fk:spKey(r.from),tk:spKey(r.to),both:r.both!==false,on:r.on!==false}));d.cities=(d.cities||[]).map(r=>({...r}))}else{d.bands=d.bands||[];d.bands.forEach(b=>b.p=b.p||{})}A.ed={kind:'tarif',id,d,before:null,only:b.dataset.only||''};A.spOpen=null;A.spQ={};draw();scrollTo(0,0)}
  else if(act==='tr-k'){A.tk=b.dataset.v;A.tb=0;A.tbd=null;draw()}
  else if(act==='tr-b'){if(A.tbd&&!(await ask('Les prix modifiés de cette tranche ne sont pas enregistrés. Continuer ?','Continuer')))return;A.tb=i;A.tbd=null;draw()}
  else if(act==='tr-bsave'){const k=A.tk||'air',x=(SV().tarif||[]).find(y=>y.id===k)||{bands:[]},T=(x.bands||[]).slice().sort((a,c)=>a.km-c.km),bd=T[A.tb||0];if(!bd||!A.tbd)return;
    const p={...(bd.p||{})};Object.entries(A.tbd).forEach(([v,n])=>{const z=Math.round(+String(n).replace(',','.'));if(z>0)p[v]=z;else delete p[v]});
    const bands=T.map(y=>y===bd?{km:y.km,p}:{km:y.km,p:y.p||{}});A.tbd=null;const ok=await S.save('tarif',k,{bands});draw();saved(ok)}
  else if(act==='tr-sp')spEdit(i,false);
  else if(act==='cv-on'){const x=cvConf();x.on=!x.on;b.setAttribute('aria-checked',x.on);await new Promise(r=>setTimeout(r,200));await cvSave(x)}
  else if(act==='lx-on'){const x=lux();x.on=!x.on;b.setAttribute('aria-checked',x.on);await new Promise(r=>setTimeout(r,200));await luxSave(x)}
  else if(act==='lx-hon'){const x=lux();if(!x.list[i])return;x.list[i].on=!x.list[i].on;b.setAttribute('aria-checked',x.list[i].on);await new Promise(r=>setTimeout(r,200));await luxSave(x)}
  else if(act==='lx-open'){A.lx={...(A.lx||{}),open:(A.lx||{}).open===i?null:i};draw()}
  else if(act==='lx-r'){const x=lux();if(!x.list[i])return;x.list[i].r=+b.dataset.v;await luxSave(x,true)}
  else if(act==='lx-del'){const x=lux(),h=x.list[i];if(!h||!(await ask('Retirer « '+h.n+' » de la liste ? Ses trajets reviennent au prix normal.','Retirer')))return;x.list.splice(i,1);A.lx={...(A.lx||{}),open:null};await luxSave(x)}
  else if(act==='lx-add'){const on=!(A.lx||{}).add;A.lx={open:null,add:on,q:'',res:[]};draw();if(on){const q=root.querySelector('#lx-q');if(q)q.focus()}}
  else if(act==='lx-pick'){const p=((A.lx||{}).res||[])[i];if(!p||b.disabled)return;b.disabled=true;
    let lat=p.lat,lng=p.lng;
    if(p.gid){let d=null;try{d=await S.api('GET','/api/lieux?'+new URLSearchParams({id:p.gid,s:lxSes(),l:'fr'}))}catch(e){}
      if(!d||!isFinite(+d.lat)||!isFinite(+d.lng)){b.disabled=false;toast('Position introuvable pour ce lieu. Réessayez.');return}lat=+d.lat;lng=+d.lng}
    const x=lux();
    if(x.list.some(h=>lxM(lat,lng,h.lat,h.lng)<60||(p.ref&&h.ref===p.ref))){b.disabled=false;toast('Cet hôtel est déjà dans la liste.');return}
    const ref=p.ref||luxTwin(p.name,lat,lng);
    x.list.push({n:String(p.name).slice(0,80),lat:+(+lat).toFixed(6),lng:+(+lng).toFixed(6),r:200,...(ref?{ref}:{}),on:true});
    A.lx={open:null,add:false,q:'',res:[]};await luxSave(x)}
  else if(act==='tr-spadd')spEdit(0,true);
  else if(act==='tr-spon'){const c0=rawConf(),L=(Array.isArray(c0.special)?c0.special:tconf().special).map(r=>({...r}));if(!L[i]||b.disabled)return;const on=L[i].on===false;L[i].on=on;b.disabled=true;b.setAttribute('aria-checked',on);b.closest('.tr-tk').classList.toggle('off',!on);await new Promise(r=>setTimeout(r,220));const ok=await S.save('tarif','conf',{...c0,special:L});draw();saved(ok)}
  else if(act==='band-add'){const L=A.ed.d.bands,l=L[L.length-1];L.push({km:l?(+l.km||0)*2||10:10,p:{}});draw()}
  else if(act==='band-del'){A.ed.d.bands.splice(i,1);draw()}
  else if(act==='sp-add'){A.ed.d.special.push({from:{},to:{},fk:'',tk:'',ft:'c',tt:'p',price:'',both:true,on:true});A.spOpen=A.ed.d.special.length-1;draw()}
  else if(act==='sp-del'){A.ed.d.special.splice(i,1);A.spOpen=null;draw()}
  else if(act==='sp-open'){A.spOpen=i;draw()}
  else if(act==='sp-close'){const r=A.ed.d.special[i??A.spOpen]||A.ed.d.special[A.spOpen];if(r&&(!r.fk||!r.tk)){toast('Choisissez le départ et l\'arrivée.');return}if(r&&!(+String(r.price).replace(',','.')>0)){toast('Indiquez un prix.');return}A.spOpen=null;draw()}
  else if(act==='sp-on'){const r=A.ed.d.special[i];r.on=!(String(r.on)!=='0'&&r.on!==false);draw()}
  else if(act==='sp-both'){A.ed.d.special[i].both=b.dataset.v==='1';draw()}
  else if(act==='sp-type'){const r=A.ed.d.special[i],w=b.dataset.w;r[w+'t']=b.dataset.v;if(!String(r[w+'k']||'').startsWith(b.dataset.v+':'))r[w+'k']='';A.spQ[i+w]='';draw()}
  else if(act==='sp-pick'){const r=A.ed.d.special[i],w=b.dataset.w;r[w+'k']=b.dataset.v;r[w+'n']=b.dataset.n||'';A.spQ[i+w]='';A.spG={};draw()}
  else if(act==='pair-add'){A.ed.d.pairs.push({a:'',b:'',km:''});draw()}
  else if(act==='promo-del'){delete A.ed.d.promo;draw();toast('Promotion supprimée. Touchez « Enregistrer » pour confirmer.')}
  else if(act==='pair-del'){A.ed.d.pairs.splice(i,1);draw()}
  else if(act==='logo-reset'){A.ed.d.logo='';draw()}
  else if(act==='greet-reset'){A.ed.d.greet='';A.ed.d.greetPos=null;draw()}
  else if(act==='geo-go'){
    const gk=b.dataset.gu||'R',tg=gk==='R'?A.ed.d:A.ed.d.units[+gk],inp=root.querySelector('[data-geo="'+gk+'"]'),v=(inp&&inp.value||'').trim();
    if(!v){toast('Collez d\'abord le lien Google Maps.');return}
    b.disabled=true;
    try{
      let g=geoParse(v),url=/^https?:\/\//i.test(v)?v:'';
      if(!g){/* lien court (maps.app.goo.gl) : le serveur le suit pour lire la position */
        if(!url){toast('Lien non reconnu. Collez le lien Google Maps, ou « latitude, longitude ».');return}
        const r=await S.api('POST','/api/geo/resolve',{url});g=r&&isFinite(r.lat)?{lat:+r.lat,lng:+r.lng}:null;if(r&&r.url)url=r.url}
      if(!g||!inMA(g.lat,g.lng)){toast(g?'Cette position n\'est pas au Maroc : vérifiez le lien.':'Aucune position trouvée dans ce lien.');return}
      tg.geo={lat:+g.lat.toFixed(6),lng:+g.lng.toFixed(6),url:url.slice(0,300)};draw();toast('Repère placé. N\'oubliez pas d\'enregistrer.')
    }catch(er){toast('Impossible de lire ce lien. Collez plutôt « latitude, longitude » (clic droit sur la carte, puis le premier nombre).')}
    finally{b.disabled=false}}
  else if(act==='geo-del'){const gk=b.dataset.gu||'R';delete (gk==='R'?A.ed.d:A.ed.d.units[+gk]).geo;draw()}
  else if(act==='unit-add'){const nid='u'+Date.now().toString(36);A.ed.d.units.push({id:nid,n:'',p:'',b:'',ph:[]});A.ed.open.add(nid);draw();const n=root.querySelector('[data-unit="'+nid+'"]');n.scrollIntoView({block:'start',behavior:'smooth'});n.querySelector('input').focus({preventScroll:true})}
  else if(act==='unit-del'){if(await ask('Retirer cet appartement ? Il disparaît à l\'enregistrement ; l\'ancienne version de la fiche reste dans « Corbeille » (historique).','Retirer')){A.ed.d.units.splice(i,1);draw()}}
  else if(act==='prog-add'){A.ed.d.prog.push(['','']);draw()}
  else if(act==='prog-del'){A.ed.d.prog.splice(i,1);draw()}
  else if(act==='pl-add'){const n=root.querySelector('#pl-n').value.trim();if(!n){toast('Donnez un nom au lieu.');return}
    const o=(SV().loc||[]).reduce((m,x)=>Math.max(m,x.o??0),-1)+1;const ok=await S.save('loc',freeId('loc',n),{o,n:n.slice(0,80),t:root.querySelector('#pl-t').value,ref:root.querySelector('#pl-z').value});draw();saved(ok)}
  else if(act==='pl-del'){const ok=await S.remove('loc',id);draw();saved(ok)}
  else if(act==='cal-prev'){A.cal.m=nextYm(A.cal.m,-1);draw()}
  else if(act==='cal-next'){A.cal.m=nextYm(A.cal.m,1);draw()}
  else if(act==='ov-prev'){A.cal.ov=(A.cal.ov||0)-28;draw()}
  else if(act==='ov-next'){A.cal.ov=(A.cal.ov||0)+28;draw()}
  else if(act==='cal-pick'){A.cal.acc=b.dataset.acc;A.cal.unit=b.dataset.unit;draw();const h=root.querySelector('.sv-cal');if(h)h.scrollIntoView({behavior:'smooth',block:'center'})}
  else if(act==='cal-res'){const r=SV().acc.find(x=>x.id===b.dataset.acc);A.cal.acc=r.id;A.cal.unit=r.units[0]?r.units[0].id:'';draw()}
  else if(act==='copy'){try{await navigator.clipboard.writeText(b.dataset.v);toast('Lien copié.')}catch(er){const i=b.previousElementSibling;if(i){i.select();toast('Sélectionné : copiez-le (Ctrl+C).')}}}
  else if(act==='cal-unlink'){const k=b.dataset.src,c=calDoc();if(!(await ask('Délier '+PLAT[k].n+' pour cet appartement ? Les dates reçues restent jusqu\'à la prochaine lecture manuelle.','Délier')))return;c.urls[k]='';const ok=await S.save('cal',calKey(),{urls:c.urls,blocks:[]});draw();toast(ok?'Lien retiré.':'Échec.')}
  else if(act==='cal-urls'){const k=b.dataset.src,c=calDoc();let v=root.querySelector('#cu-'+k).value.trim().replace(/^webcal:\/\//i,'https://');
    if(!v){toast('Collez d\'abord le lien iCal de '+PLAT[k].n+'.');return}
    if(!/^https:\/\//i.test(v)){toast('Un lien iCal commence par https://');return}
    c.urls[k]=v;const ok=await S.save('cal',calKey(),{urls:c.urls,blocks:[]});if(!ok){toast('Échec de l\'enregistrement. Rechargez la page et réessayez.');return}
    const r=await calApi('sync',{});if(r){const st=calDoc().sync[k];toast(st&&st.ok?'LINKED · '+PLAT[k].n+' lu : '+st.n+' période(s).':'Lien enregistré, mais la lecture a échoué : '+((st&&st.err)||'erreur'))}}
  else if(act==='cal-sync'){const r=await calApi('sync',{});if(r)toast('Calendriers lus.')}
  else if(act==='cal-add'){const a=root.querySelector('#cb-a').value,bb=root.querySelector('#cb-b').value,t=root.querySelector('#cb-t').value.trim();
    if(!a||!bb||bb<=a){toast('Choisissez une arrivée et un départ après l\'arrivée.');return}
    A.cal.m=a.slice(0,7);const r=await calApi('block',{a,b:bb,t});if(r)toast('Dates bloquées. Airbnb et Booking les recevront à leur prochaine lecture.')}
  else if(act==='cal-del'){const k=calDoc().blocks[i];if(k){const r=await calApi('unblock',{a:k.a,b:k.b,src:k.src,t:k.t||''});if(r&&r.why==='resa')toast('Ces dates viennent d\'une réservation en cours : annulez la réservation et elles se libèrent seules.')}}
});
})();
window.Admin.open();
