/* Private transfers: search bar with place autocomplete, priced vehicle options,
   contact details, payment choice. State lives in T so it survives page changes. */
(function(){
const {esc,money,payAmt,curNote,iso,addDays}=K;
const today=()=>iso(new Date());
const T={kind:'air',trip:'one',from:null,to:null,date:iso(addDays(new Date(),7)),time:'12:00',rdate:'',rtime:'12:00',n:2,step:'opt',veh:null,flight:'',seat:0,c:{fn:'',ln:'',mail:'',cc:'+212',tel:''},pay:'full',ok:false,ref:''};
const ICON={
 air:'<path d="M10.5 3.5 13 12l6 3v2l-6-1.5V20l2 1.5V23l-3.5-1L8 23v-1.5l2-1.5v-4.5L4 17v-2l6-3V3.5a1.2 1.2 0 0 1 .5 0z" transform="rotate(45 12 12) scale(.9) translate(1 1)"/>',
 rail:'<rect x="6" y="3" width="12" height="14" rx="3"/><path d="M6 11h12M9 21l1.5-4M15 21l-1.5-4M9.5 14h.01M14.5 14h.01"/>',
 port:'<path d="M12 4v16M8 8h8M5 14a7 7 0 0 0 14 0"/><circle cx="12" cy="4" r="1.5"/>',
 hotel:'<path d="M3 19V6M3 15h18v4M21 15v-2a3 3 0 0 0-3-3h-7v5"/><circle cx="7" cy="11" r="1.8"/>',
 pin:'<path d="M12 21s7-6.2 7-11a7 7 0 0 0-14 0c0 4.800 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>'
};
const ico=t=>t==='addr'?ico('pin'):'<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'+(ICON[t==='sabor'?'hotel':t]||ICON.pin)+'</svg>';
const NM=l=>window.I18N?I18N.t(l.name):l.name;/* nom du lieu dans la langue de la page */
const still=()=>{try{return matchMedia('(prefers-reduced-motion: reduce)').matches}catch(e){return false}};
const dfr=d=>new Date(d+'T12:00').toLocaleDateString(window.I18N?I18N.LOC:'fr-FR',{weekday:'short',day:'numeric',month:'short'});
const dur=m=>m<60?m+' min':Math.floor(m/60)+' h '+String(m%60).padStart(2,'0');
const plus=(t,m)=>{const [h,mi]=t.split(':').map(Number),x=(h*60+mi+m)%1440;return String(Math.floor(x/60)).padStart(2,'0')+':'+String(x%60).padStart(2,'0')};
const sub=l=>l.ext?(l.kind?l.kind+' · ':'')+(l.sub||l.city):(Loc.LABEL[l.type]||'Lieu')+' · '+l.city;
/* ---------- price ----------
   Airport to city and same city: fixed price by distance band, per vehicle (admin: Transferts > Tarifs, one table for airport
   transfers and one for city transfers). City X to city Y: distance by road x price per km (admin: Prix au km). The distance, the "outside Marrakech" flag and the minimum notice all come from the server
   (/api/distance, same code as the booking), so the price shown is the price charged. If the server does not
   answer, an estimate is shown and the server has the last word at booking time. */
const DEF={lead_air:30,lead_city:30,lead_out:60,out_km:10,rate:7.7,short_km:5,short_price:50};
const PAIRS=[['Marrakech','Casablanca',230],['Marrakech','Fès',550]];
const SPECIAL=[{from:{t:'city',v:'Taghazout'},to:{t:'place',v:'aga'},price:300,both:true,on:true}];
const nrm=x=>String(x||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim();
/* single price curve (replaces fixed bands and the per-km price): same rule as curve_conf()/curve_price() on the server; berline = max(min, b + c × km^e), × vehicle coefficient, rounded to 5 */
const CURVE={on:true,b:65,c:15,e:.85,a:0,min:140,amin:190,m:{minivan:1.28,classev:1.85,landcruiser:2.15}};
function curveConf(r){
  r=r&&typeof r==='object'?r:{};const f=(k,lo,hi)=>{const v=parseFloat(String(r[k]).replace(',','.'));return isFinite(v)&&v>=lo&&v<=hi?v:CURVE[k]},m={};
  Object.entries(r.m&&typeof r.m==='object'?r.m:CURVE.m).forEach(([k,x])=>{x=parseFloat(String(x).replace(',','.'));if(x>=.5&&x<=10)m[String(k).replace(/[^a-z0-9_-]/gi,'')]=x});
  return {on:![false,0,'0','off','non'].includes(r.on),b:f('b',0,2000),c:f('c',0,200),e:f('e',.3,1.2),a:f('a',0,1000),min:Math.round(f('min',0,5000)),amin:Math.round(f('amin',0,5000)),m};
}
const r5=x=>Math.round(x/5)*5;
const curvePrice=(cv,km,air,rf,m)=>r5(Math.max(air?cv.amin:cv.min,r5((cv.b+cv.c*Math.pow(km,cv.e)+(air?cv.a:0))*rf))*m);
const conf=()=>{const c=(SV.tarif||[]).find(x=>x.id==='conf')||{},n=k=>{const v=parseFloat(String(c[k]).replace(',','.'));return isFinite(v)&&v>=0?v:DEF[k]};
  return {lead_air:n('lead_air'),lead_city:n('lead_city'),lead_out:n('lead_out'),out_km:n('out_km')||10,rate:n('rate')||7.7,short_on:![false,0,'0','off','non'].includes(c.short_on),short_km:n('short_km')||5,short_price:n('short_price')||50,cities:Array.isArray(c.cities)?c.cities:Array.isArray(c.rates)?c.rates:[{city:'Marrakech',rate:7.7,lead_out:60,lead_city:30}],mult:c.mult&&typeof c.mult==='object'?c.mult:{},pairs:Array.isArray(c.pairs)?c.pairs:PAIRS.map(p=>({a:p[0],b:p[1],km:p[2]})),special:Array.isArray(c.special)?c.special:SPECIAL,lux:c.lux&&typeof c.lux==='object'?c.lux:null,curve:curveConf(c.curve)}};
const bands=kind=>((SV.tarif||[]).find(x=>x.id===kind)||{}).bands||[];
const leadTxt=m=>m>=60&&m%60===0?(m/60)+' h':m+' min';
const cityRow=(city,c)=>c.cities.find(x=>nrm(x.city)===nrm(city))||{},num=v=>{const x=parseFloat(String(v).replace(',','.'));return isFinite(x)&&x>=0&&v!==''&&v!=null?x:null};
const rateFor=(city,c)=>{const v=num(cityRow(city,c).rate);return v>0?v:c.rate};
/* special routes (admin: Transferts > Trajets spéciaux): one fixed price, both ends are a whole city or one catalogue place; same rule as special_fare() on the server (estimate only, the server decides) */
/* prix au km dégressif entre villes : 7,0 jusqu'à 100 km, 5,5 jusqu'à 200, 3,5 au-delà (même règle que km_equiv() du serveur) */
function kmEq(k){return (Math.min(k,100)*7+Math.max(0,Math.min(k,200)-100)*5.5+Math.max(0,k-200)*3.5)/7.7}
/* prix propres à chaque véhicule d'un trajet spécial (règle avec « pv »), sinon null */
function specialPv(A,B,c){
  const at=(e,L)=>e&&(e.t==='place'?L.id===e.v:e.t==='city'&&L.type!=='air'&&nrm(L.city)===nrm(e.v));
  for(const r of c.special||[]){
    if(r.on===false||r.on==='off'||!(num(r.price)>0))continue;
    if((at(r.from,A)&&at(r.to,B))||(r.both!==false&&at(r.from,B)&&at(r.to,A))){const tm=r.tmp&&r.tmp.pv&&Date.now()<Date.parse(r.tmp.until);if(tm)return {...r.tmp.pv,_ov:1};return r.pv&&typeof r.pv==='object'?r.pv:null}
  }
  return null;
}
function specialFare(A,B,c){
  const at=(e,L)=>e&&(e.t==='place'?L.id===e.v:e.t==='city'&&L.type!=='air'&&nrm(L.city)===nrm(e.v));
  for(const r of c.special||[]){
    if(r.on===false||r.on==='off')continue;
    const p=num(r.price);if(!(p>0))continue;
    if(at(r.from,A)&&at(r.to,B))return p;
    if(r.both!==false&&at(r.from,B)&&at(r.to,A))return p;
  }
  return null;
}
/* luxury hotels (admin: Transferts > Hôtels de luxe): an amount added to each leg when the pick-up or the drop-off is one of the listed places (a point and a radius in metres); counted once per leg; same rule as lux_fare() on the server */
function luxFare(A,B,c){
  const x=c.lux;if(!x||[false,0,'0','off','non'].includes(x.on)||!Array.isArray(x.list))return 0;
  const rad=d=>d*Math.PI/180,m=(a,b,p,q)=>{const h=Math.sin(rad(p-a)/2)**2+Math.cos(rad(a))*Math.cos(rad(p))*Math.sin(rad(q-b)/2)**2;return 2*6371000*Math.asin(Math.min(1,Math.sqrt(h)))};
  let best=0;
  for(const h of x.list){
    if(!h||h.on===false||h.on==='off'||!(+h.lat)||!(+h.lng))continue;
    const pts=[[+h.lat,+h.lng]],z=h.ref&&Loc.get(h.ref);if(z)pts.push([z.lat,z.lng]);
    const r=Math.max(50,Math.min(1000,Math.round(+h.r)||200));
    if(!pts.some(p=>[A,B].some(e=>m(p[0],p[1],+e.lat,+e.lng)<=r)))continue;
    best=Math.max(best,num(h.price)||num(x.price)||50);
  }
  return best;
}
/* short trip inside one city (no airport): one fixed price for every vehicle; same rule as short_fare() on the server */
function shortFare(A,B,k,c){
  const na=nrm(A.city),nb=nrm(B.city);
  if(!c.short_on||!na||na!==nb||k>=c.short_km||A.type==='air'||B.type==='air')return null;
  return num(cityRow(A.city,c).short)||c.short_price;
}
/* price coefficient of a vehicle on the per-km price: set in admin (Transferts > mult), else mean of vehicle price / first vehicle price over the fixed bands (rounded to 0.05); same rule as vehicle_mult() on the server */
function vmult(v){
  const c=conf(),m=num((c.mult||{})[v.id]);if(m>0)return m;
  const F=SV.fleet||[],ref=F[0]&&F[0].id;if(!ref||ref===v.id)return 1;
  let s=0,n=0;['air','city'].forEach(k=>bands(k).forEach(b=>{const a=+((b.p||{})[ref])||0,x=+((b.p||{})[v.id])||0;if(a>0&&x>0){s+=x/a;n++}}));
  return n?Math.round(s/n*20)/20:1;
}
function one(v,t,back){
  t=t||trip();
  const x=+t.lux||0;
  if(t.short!=null){const q=t.pv&&+t.pv[v.id];if(t.pv&&t.pv._ov&&!(q>0))return 0;const cv=conf().curve,f=q>0?q:t.short;return (cv.on&&f>0?Math.max(f,t.air?cv.amin:cv.min):f)+x}   /* jamais sous le minimum de la courbe (même règle que transfer_leg_price) */
  const c=conf(),cv=c.curve;
  if(cv.on&&t.k>0){const p=curvePrice(cv,t.k,!!t.air,(back?t.rb:t.r)/c.rate,cv.m[v.id]??vmult(v));return p?p+x:0}   /* la courbe passe AVANT les tranches (même ordre que transfer_leg_price) */
  if(!t.out){const b=bands(T.kind).slice().sort((a,b)=>a.km-b.km).find(x=>t.k<=x.km);if(b){const p=+((b.p||{})[v.id])||0;return p?p+x:0}}
  const p=Math.round(kmEq(t.k)*(back?t.rb:t.r)*vmult(v));return p?p+x:0;
}
const API=window.SV_API||'https://admin.saborvoyage.com';
const tripKey=()=>T.from&&T.to?[T.from.lat,T.from.lng,T.to.lat,T.to.lng].join(','):'';
function estimate(){
  const c=conf(),A=T.from,B=T.to;let k=Loc.km(A,B);
  const area=x=>{x=nrm(x);return ['agafay','ourika','imlil','oukaimeden','lalla takerkoust'].includes(x)?'marrakech':x},na=area(A.city),nb=area(B.city),pr=na&&nb&&na!==nb&&c.pairs.find(p=>(nrm(p.a)===na&&nrm(p.b)===nb)||(nrm(p.a)===nb&&nrm(p.b)===na));
  if(pr)k=+pr.km;
  const inter=!na||!nb||na!==nb,rak=A.id==='rak'||B.id==='rak';
  return {k,lux:luxFare(A,B,c),air:A.type==='air'||B.type==='air',short:specialFare(A,B,c)??shortFare(A,B,k,c),pv:specialPv(A,B,c),m:Loc.minutes(k),r:rateFor(A.city,c),rb:rateFor(B.city,c),out:inter,lead:rak?c.lead_air:inter||k>=c.out_km?(num(cityRow(A.city,c).lead_out)??c.lead_out):(num(cityRow(A.city,c).lead_city)??c.lead_city),est:true};
}
function trip(){
  const key=tripKey();if(T.dist&&T.dist.key===key)return T.dist;
  return estimate();
}
/* ask the server once per trip (road distance, outside Marrakech, minimum notice), then use it */
function dist(){
  const key=tripKey();if(!key||(T.dist&&T.dist.key===key))return Promise.resolve();
  return fetch(API+'/api/distance?a='+T.from.lat+','+T.from.lng+'&b='+T.to.lat+','+T.to.lng,{credentials:'omit'})
   .then(r=>r.ok?r.json():Promise.reject()).then(d=>{if(!(+d.km>0))throw 0;T.dist={key,k:+d.km,m:+d.min,r:+d.rate||conf().rate,rb:+d.rate_back||conf().rate,out:!!d.out,lead:+d.lead,short:d.short==null?null:+d.short,pv:d.pv?(d.ov?{...d.pv,_ov:1}:d.pv):null,lux:+d.lux||0,air:!!d.air}})
   .catch(()=>{T.dist={...estimate(),key}});
}
function road(){
  const key=tripKey();
  if(!key||(T.dist&&T.dist.key===key)||T.pend===key)return false;
  T.pend=key;dist().finally(()=>{T.pend='';if(document.querySelector('.wrap.tp'))page()});
  return true;
}
/* offre flash (flash.js) : remise sur chaque trajet à sa date ; le serveur applique la même règle */
const fl1=(v,x,d)=>window.Flash&&d&&x>0?Flash.total('trf',v.id,d,x).price:x;
function total(v){return fl1(v,one(v),T.date)+(T.trip==='ret'?fl1(v,one(v,null,true),T.rdate):0)}
function flashOff(v){return Math.round(((one(v)+(T.trip==='ret'?one(v,null,true):0))-total(v))*100)/100}
/* Sabor Voyage numbers: tel1 = phone (calls), wa = the number dedicated to WhatsApp (falls back to tel1 if empty) */
function manager(){const s=SV.site||{},tel=String(s.tel1||''),wa=String(s.wa||tel);return {n:'Sabor Voyage',tel,watel:wa,wa:'https://wa.me/'+wa.replace(/\D/g,'')}}
/* minimum notice before pick-up, in Morocco time (the server applies the same rule when you pay) */
function leadErr(){
  if(!T.from||!T.to||!T.date)return '';
  const lead=trip().lead,f=ms=>new Date(ms).toLocaleString('sv-SE',{timeZone:'Africa/Casablanca'}).slice(0,16);
  return lead>0&&T.date+' '+T.time<f(Date.now()+lead*6e4)?'Réservation en ligne possible au moins '+leadTxt(lead)+' avant la prise en charge. Pour un départ plus proche, écrivez-nous sur WhatsApp.':'';
}

function lateNow(){try{if(T.from&&T.to&&T.date&&(T.dist||(T.from.lat!=null&&T.to.lat!=null))){const m=leadErr();return m?lateHTML(m):''}}catch(e){}return ''}
/* which places a field may offer: an airport transfer has an airport at one end, a city transfer has none */
const isAir=l=>l&&l.type==='air';
const KIC={
 air:'<svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true"><path d="M21.5 15.500v-1.800l-7.500-4.700V4.200a2 2 0 0 0-4 0V9l-7.500 4.700v1.800l7.500-2.300v4.600l-2 1.500V21l4-1.100 4 1.100v-1.700l-2-1.500v-4.600z"/></svg>',
 city:'<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.900" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18M5 21V8l6-3v16M11 21V11h7a1 1 0 0 1 1 1v9M8 10v.01M8 14v.01M8 18v.01M14.500 14.500v.01M14.500 18v.01"/></svg>'
};
/* Quels lieux proposer dans un champ. Si l'autre bout est un aéroport, l'autre champ propose tout sauf les aéroports.
   Si l'autre bout est une ville ou un hôtel, on propose TOUT (ville, gare, hôtel, aéroport) : un trajet Ouarzazate → Marrakech est valable.
   Ici, le type de transfert ne filtre jamais ce que le client peut chercher en tapant (bug : « Marrakech centre » n'apparaissait pas). */
function modeFor(k,typed){const o=k==='from'?T.to:T.from;if(isAir(o))return 'city';if(o)return '';if(T.kind==='city')return typed?'':'city';return typed?'':k==='from'?'air':'city'}
/* ---------- search bar ---------- */
function barHTML(){
  const pax=Array.from({length:8},(_,i)=>'<option value="'+(i+1)+'"'+(T.n===i+1?' selected':'')+'>'+(i+1)+'</option>').join('')+'<option value="9"'+(T.n>8?' selected':'')+'>Plus de 8</option>';
  const ac=(k,lab,ph)=>'<div class="tb-f tb-ac"><label><span>'+lab+'</span><input data-ac="'+k+'" role="combobox" aria-autocomplete="list" aria-expanded="false" autocomplete="off" placeholder="'+ph+'" value="'+esc(T[k]?NM(T[k]):'')+'"></label><ul class="tb-list" role="listbox" hidden></ul></div>';
  const air=T.kind==='air';
  return '<div class="tb-kind" role="radiogroup" aria-label="Type de transfert"><label'+(air?' class="on"':'')+'><input type="radio" name="tb-kind" value="air"'+(air?' checked':'')+'>'+KIC.air+'<span>Transfert aéroport</span></label><label'+(air?'':' class="on"')+'><input type="radio" name="tb-kind" value="city"'+(air?'':' checked')+'>'+KIC.city+'<span>Transfert ville</span></label></div>'+
   '<p class="tb-sub">'+(air?'Depuis ou vers un aéroport, avec suivi de votre vol.':'Dans une ville ou entre deux villes, de porte à porte.')+'</p>'+
   '<div class="tb-trip" role="radiogroup" aria-label="Aller simple ou aller-retour"><label><input type="radio" name="tb-trip" value="one"'+(T.trip==='one'?' checked':'')+'>Aller simple</label><label><input type="radio" name="tb-trip" value="ret"'+(T.trip==='ret'?' checked':'')+'>Aller-retour</label></div>'+
   '<div class="tb-row'+(T.trip==='ret'?' ret':'')+'"><div class="tb-pl">'+ac('from','Lieu de prise en charge',air?'Aéroport ou hôtel':'Hôtel, quartier, ville')+
   '<button type="button" class="tb-swap" aria-label="Inverser départ et destination"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 8h14l-3-3M20 16H6l3 3"/></svg></button>'+
   ac('to','Destination',air?'Hôtel, riad ou aéroport':'Hôtel, quartier, ville')+'</div><div class="lm-slot"></div><div class="tb-wh">'+
   '<div class="tb-f tb-d"><label><span>Date et heure</span><span class="tb-dt">'+Cal.date('data-k="date"',T.date,{min:today()})+Cal.time('data-k="time"',T.time)+'</span></label></div>'+
   (T.trip==='ret'?'<div class="tb-f tb-d"><label><span>Retour</span><span class="tb-dt">'+Cal.date('data-k="rdate"',T.rdate,{min:T.date})+Cal.time('data-k="rtime"',T.rtime)+'</span></label></div>':'')+
   '<div class="tb-f tb-n"><label><span>Passagers</span><select data-k="n">'+pax+'</select></label></div>'+
   '<button class="btn tb-go">Rechercher</button></div></div><p class="tb-err" role="alert" hidden></p><div class="tb-late-slot">'+lateNow()+'</div>';
}
/* sober clock drawn by hand (Nim had no credits): ring, 12 ticks, hands a few minutes from the hour */
const CLOCK='<svg class="tb-clk" viewBox="0 0 48 48" width="44" height="44" fill="none" stroke="currentColor" stroke-linecap="round" aria-hidden="true"><circle cx="24" cy="24" r="21" stroke-width="1.6"/><path d="M24 6.500v3M24 38.500v3M6.500 24h3M38.500 24h3" stroke-width="1.6"/><path d="M24 24V13M24 24l7.500 4.200" stroke-width="2.200"/><circle cx="24" cy="24" r="1.600" fill="currentColor" stroke="none"/></svg>';
const lateHTML=m=>'<div class="tb-late" role="status">'+CLOCK+'<div><b>Départ trop proche</b><p>'+esc(m)+'</p></div></div>';
function mount(el){
  const f=document.createElement('form');f.className='tb';f.noValidate=true;f.innerHTML=barHTML();el.replaceChildren(f);
  /* carte du trajet : une seule, replacée dans le formulaire à chaque redessin, mise à jour à chaque lieu choisi */
  const mapInfo=()=>{if(!T.from||!T.to||T.from.lat==null||T.to.lat==null)return null;
    const t=trip(),vs=(SV.fleet||[]).filter(v=>(+v.seats||0)>=T.n&&(+v.min||1)<=T.n&&one(v,t)>0),p=vs.length?Math.min(...vs.map(total)):0;
    return {time:dur(t.m),km:t.k+' km',est:!!t.est,price:p>0?payAmt(p):''}};
  const sync=()=>{const s=f.querySelector('.lm-slot');if(!s||!window.Route)return;
    const a=T.from&&T.from.lat!=null?T.from:null,b=T.to&&T.to.lat!=null?T.to:null;
    const m=Route.live(s);m.set(a,b,mapInfo())};
  const redraw=()=>{f.innerHTML=barHTML();sync()};
  sync();
  const late=()=>{const e=f.querySelector('.tb-late-slot');if(e)e.innerHTML=lateNow()};
  const err=t=>{const e=f.querySelector('.tb-err');e.textContent=t;e.hidden=!t;if(t&&window.Stats)Stats.err(t,{k:'tr',i:'',u:'',x:'search'})};
  const other=k=>k==='from'?T.to:T.from;
  function show(inp){
    const k=inp.dataset.ac,ul=inp.closest('.tb-ac').querySelector('.tb-list'),o=other(k);
    const md=modeFor(k,!T[k]&&!!inp.value.trim()),res=Loc.search(T[k]?'':inp.value,o&&md!=='air'?o.city:'',o?o.id:'',md);
    const q=inp.value.trim(),ext=!T[k]&&q.length>=3&&md!=='air'&&!!window.Geo;
    const head=!inp.value||T[k]?'<li class="tb-h" role="presentation">'+(md==='air'?'Aéroports':o?'Lieux fréquents à '+esc(o.city):'Lieux fréquents')+'</li>':'';
    draw(ul,res,head,-1,ext);inp.setAttribute('aria-expanded',String(!ul.hidden));
    clearTimeout(inp._t);if(!ext)return;
    /* autres adresses (OpenStreetMap ou Google) : hôtels, riads, villas, rues de tout le Maroc */
    inp._t=setTimeout(()=>{Geo.search(q,o&&o.lat!=null?{lat:o.lat,lng:o.lng}:null).then(x=>{
      if(inp.value.trim()!==q||T[k]||document.activeElement!==inp)return;
      const seen=new Set(res.map(r=>r.name.toLowerCase()));x=x.filter(r=>!seen.has(r.name.toLowerCase())).slice(0,6);
      const loc=res;
      /* l'entrée libre garde le centre de sa zone (le serveur n'accepte que celui-là) : on ne la déplace jamais vers un résultat de recherche */
      draw(ul,[...loc,...x],head,x.length?loc.length:-1,false);inp.setAttribute('aria-expanded',String(!ul.hidden));
    }).catch(()=>{if(inp.value.trim()===q)draw(ul,res,head,-1,false)})},220);
  }
  function draw(ul,res,head,extAt,wait){
    ul._res=res;ul._i=-1;const src=Geo&&Geo.mode()==='google'?'Google':'© OpenStreetMap';
    ul.innerHTML=head+res.map((l,i)=>(i===extAt?'<li class="tb-h" role="presentation">Autres adresses <span class="tb-src">'+src+'</span></li>':'')+'<li role="option" data-i="'+i+'">'+ico(l.type)+'<span><b>'+esc(l.name)+'</b><small>'+esc(sub(l))+'</small></span></li>').join('')+(wait?'<li class="tb-h tb-wait" role="presentation">Recherche d\'autres adresses…</li>':'');
    ul.hidden=!res.length&&!wait;fitList(ul);
  }
  function hide(inp){const ul=inp.closest('.tb-ac').querySelector('.tb-list');ul.hidden=true;inp.setAttribute('aria-expanded','false');document.body.classList.remove('ac-on')}
  /* mobile : la liste s'arrête au-dessus du clavier, et la barre du bas se cache pendant la saisie */
  function fitList(ul){if(ul.hidden){document.body.classList.remove('ac-on');return}document.body.classList.add('ac-on');ul.style.maxHeight='';
    const vv=window.visualViewport,h=vv?vv.height+vv.offsetTop:innerHeight,top=ul.getBoundingClientRect().top;
    const room=Math.floor(h-top-12);if(room>0&&room<340)ul.style.maxHeight=Math.max(room,150)+'px'}
  function pick(inp,l){
    if(l.g&&l.lat==null){inp.value=l.name;hide(inp);Geo.resolve(l).then(x=>{if(inp.value===l.name)pick(inp,x)}).catch(()=>err('Adresse introuvable, essayez une autre proposition.'));return}
    T[inp.dataset.ac]=l;inp.value=NM(l);hide(inp);err('');if(T.from&&T.to)dist().then(()=>{late();sync()},()=>{late();sync()});late();sync();
    /* mobile : une fois le trajet connu, le clavier se ferme pour laisser voir la carte se dessiner */
    if(T.from&&T.to){if(matchMedia('(pointer:coarse)').matches)inp.blur();setTimeout(()=>{const s=f.querySelector('.lm-slot');if(s&&s.isConnected)s.scrollIntoView({block:'nearest',behavior:still()?'auto':'smooth'})},380)}
    if(T.from&&T.to&&!isAir(T.from)&&!isAir(T.to)&&T.kind==='air'){T.kind='city';redraw();return}
    if(isAir(l)&&T.kind==='city'){T.kind='air';redraw();const n=f.querySelector('[data-ac='+(inp.dataset.ac==='from'?'to':'from')+']');if(!T[n.dataset.ac])n.focus();return}
    if(inp.dataset.ac==='from'&&!T.to){const n=f.querySelector('[data-ac=to]');n.focus()}}
  f.addEventListener('focusin',e=>{if(e.target.dataset.ac){window.Route&&Route.warm();e.target.select();show(e.target)}});
  f.addEventListener('input',e=>{const i=e.target;if(i.dataset.ac){const had=T[i.dataset.ac];T[i.dataset.ac]=null;if(had)sync();show(i)}});
  f.addEventListener('focusout',e=>{const i=e.target;if(i.dataset.ac)setTimeout(()=>{if(document.activeElement!==i&&!(i.closest('.tb-ac').querySelector('.tb-list').matches(':active')))hide(i)},160)});
  /* souris : on choisit dès l'appui (l'input garde le focus). Tactile : on choisit au « click », sinon un
     glissement du doigt pour faire défiler la liste validait la première ligne et la fermait */
  const choose=li=>{const ul=li.parentNode;pick(ul.closest('.tb-ac').querySelector('input'),ul._res[+li.dataset.i])};
  f.addEventListener('pointerdown',e=>{const li=e.target.closest('.tb-list li');if(!li)return;if(e.pointerType==='mouse'){e.preventDefault();if(li.dataset.i)choose(li)}});
  f.addEventListener('mousedown',e=>{if(e.target.closest('.tb-list'))e.preventDefault()});
  f.addEventListener('click',e=>{const li=e.target.closest('.tb-list li[data-i]');if(li&&li.parentNode.isConnected&&!li.parentNode.hidden)choose(li)});
  f.addEventListener('keydown',e=>{
    const i=e.target;if(!i.dataset.ac)return;const ul=i.closest('.tb-ac').querySelector('.tb-list'),items=[...ul.querySelectorAll('li[data-i]')];
    if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();if(ul.hidden)show(i);ul._i=Math.max(0,Math.min(items.length-1,(ul._i??-1)+(e.key==='ArrowDown'?1:-1)));items.forEach((x,n)=>x.classList.toggle('on',n===ul._i));items[ul._i]&&items[ul._i].scrollIntoView({block:'nearest'})}
    else if(e.key==='Enter'&&!ul.hidden&&items.length){e.preventDefault();pick(i,ul._res[Math.max(0,ul._i)])}
    else if(e.key==='Escape')hide(i);
  });
  f.addEventListener('change',e=>{
    const t=e.target;
    if(t.name==='tb-kind'){T.kind=t.value;if(T.kind==='city'){if(isAir(T.from))T.from=null;if(isAir(T.to))T.to=null}else if(!isAir(T.from)&&!isAir(T.to))T.from=null;T.veh=null;T.step='opt';redraw();if(document.querySelector('.wrap.tp'))page()}
    else if(t.name==='tb-trip'){T.trip=t.value;if(T.trip==='ret'&&(!T.rdate||T.rdate<T.date))T.rdate=iso(addDays(new Date(T.date+'T12:00'),7));redraw();if(document.querySelector('.wrap.tp'))page()}
    else if(t.dataset.k){T[t.dataset.k]=t.dataset.k==='n'?+t.value:t.value;if(t.dataset.k==='n')sync();if(t.dataset.k==='date'&&T.rdate&&T.rdate<T.date){T.rdate=T.date;redraw()}else late()}
  });
  f.addEventListener('click',e=>{if(e.target.closest('.tb-swap')){[T.from,T.to]=[T.to,T.from];redraw()}});
  f.addEventListener('submit',async e=>{
    e.preventDefault();
    /* texte tapé sans choisir dans la liste : on prend la meilleure proposition (liste du site, sinon Google/OSM) ; rien de trouvé = on demande de choisir. Jamais de point hérité ni inventé. */
    for(const k of ['from','to']){const i=f.querySelector('[data-ac='+k+']'),q=i.value.trim();if(!T[k]&&q){const o=other(k),md=modeFor(k,true),r=Loc.search(q,o&&md!=='air'?o.city:'',o?o.id:'',md);
      let pickd=r[0];
      if(!pickd&&window.Geo){try{const x=await Geo.search(q,null);pickd=x[0]&&(x[0].lat!=null?x[0]:await Geo.resolve(x[0]))}catch(_){}}
      if(!pickd){err('Lieu introuvable : choisissez une proposition dans la liste.');i.focus();return}
      T[k]=pickd;i.value=NM(pickd)}}
    if(!T.from){err('Indiquez le lieu de prise en charge.');f.querySelector('[data-ac=from]').focus();return}
    if(!T.to){err('Indiquez la destination.');f.querySelector('[data-ac=to]').focus();return}
    if(isAir(T.from)||isAir(T.to))T.kind='air';
    if(T.kind==='air'&&!isAir(T.from)&&!isAir(T.to)){err('Pour un transfert aéroport, le départ ou la destination doit être un aéroport.');return}
    if(T.from.id===T.to.id){err('Le départ et la destination sont identiques.');return}
    if(!T.date||T.date<today()){err('Choisissez une date à venir.');return}
    if(T.trip==='ret'&&(T.rdate+T.rtime)<=(T.date+T.time)){err('Le retour doit être après l\'aller.');return}
    const go=f.querySelector('.tb-go');go.disabled=true;
    dist().then(()=>{go.disabled=false;
      const le=leadErr();if(le){err(le);return}
      err('');T.step='opt';T.veh=null;
      window.Stats&&Stats.search(T);
      if(/\/transfert\/?$/.test(location.pathname)){page();scrollTo(0,0)}else SVgo('transfert')});
  });
}

/* ---------- results and steps ---------- */
/* Lignes du récapitulatif latéral : remise et montant dû selon la formule choisie (même calcul que l'étape paiement) */
function sideDue(){
  const t0=total(T.veh),dd=window.Promo?Promo.disc(t0,'transfer',T.pay):0,S=K.split(t0,dd,T.pay);
  const fo=flashOff(T.veh);
  return (fo>0?'<p class="trow"><span>Offre flash</span><span>−'+payAmt(fo)+'</span></p>':'')+(dd?'<p class="trow"><span>Remise (code promo)</span><span>−'+payAmt(dd)+'</span></p><p class="trow"><span>Nouveau total</span><span>'+payAmt(S.net)+'</span></p>':'')+K.dueBox(S,'k-duebox','Reste à payer au chauffeur');
}
function journey(){
  const {k,m}=trip(),leg=(d,t,a,b)=>'<ol class="tl"><li><small>'+dfr(d)+' · '+t+'</small><b>'+esc(a.name)+'</b><span>'+esc(sub(a))+'</span></li><li><small>'+dfr(d)+' · '+plus(t,m)+'</small><b>'+esc(b.name)+'</b><span>'+esc(sub(b))+'</span></li></ol>';
  let h='<section class="tcard"><h3>Votre trajet</h3><div class="troute" data-route></div>'+leg(T.date,T.time,T.from,T.to)+(T.trip==='ret'?'<h4>Retour</h4>'+leg(T.rdate,T.rtime,T.to,T.from):'')+
   '<p class="tfact"><b>Durée du trajet</b>Environ '+dur(m)+' · '+k+' km</p>';
  if(T.veh){h+='<p class="tfact"><b>Véhicule</b>'+esc(T.veh.n)+' · '+T.veh.seats+' places · '+T.veh.bags+' valises</p><p class="tfact"><b>Passagers</b>'+T.n+(T.seat?' · '+T.seat+' siège'+(T.seat>1?'s':'')+' enfant':'')+'</p>'}
  h+='</section><section class="tcard"><h3>Conditions</h3><ul class="tck"><li><b>Modification ou annulation gratuite</b>jusqu\'à 48 h avant la prise en charge</li><li><b>Prix fixe</b>chauffeur, carburant et péages compris</li><li><b>'+(isAir(T.from)?'Accueil personnalisé</b>pancarte à votre nom à l\'aéroport':'Chauffeur ponctuel</b>attente gratuite : 15 minutes')+'</li></ul><a href="/conditions" data-cgv class="tlink">Lire les conditions générales</a></section><section class="tcard"><h3>Comment ça se passe</h3>'+steps(true)+'</section>';
  if(T.veh){const p=one(T.veh),t=trip();h+='<section class="tcard"><h3>Détail du prix</h3>'+(t.short!=null?'<p class="trow"><span>Court trajet en ville</span><span>Prix fixe</span></p>':!conf().curve.on&&(t.out||!bands(T.kind).some(b=>k<=b.km))?'<p class="trow"><span>Tarif au kilomètre</span><span>'+k+' km × '+money(t.r)+' par km, tout compris</span></p>':'')+'<p class="trow"><span>Aller</span><span>'+money(p)+'</span></p>'+(T.trip==='ret'?'<p class="trow"><span>Retour</span><span>'+money(one(T.veh,t,true))+'</span></p>':'')+(T.seat?'<p class="trow"><span>Siège enfant</span><span>Gratuit</span></p>':'')+'<p class="trow tot"><span>Prix total<small>Taxes comprises</small></span><span>'+payAmt(total(T.veh))+'</span></p>'+(T.step==='pay'?sideDue():'')+'</section>'}
  return h;
}
function options(){
  const air=isAir(T.from)?T.from:isAir(T.to)?T.to:null,arr=isAir(T.from);
  const t=trip(),k=t.k,far=k>1500;
  if(T.n>8){const m=manager(),msg='Bonjour Sabor Voyage, nous sommes un groupe de plus de 8 personnes et souhaitons un transfert de '+T.from.name+' à '+T.to.name+' le '+T.date+' à '+T.time+'.';
    return '<section class="tcard tfar"><p class="tkick">Groupe de plus de 8 personnes</p><h2>Nous organisons votre transfert de groupe</h2><p>Minibus ou plusieurs véhicules : notre équipe vous répond en quelques minutes avec un prix fixe.</p><div class="tfar-a"><a class="btn wa" href="'+esc(m.wa)+'?text='+encodeURIComponent(msg)+'" target="_blank" rel="noopener">Écrire à '+esc(m.n)+' sur WhatsApp</a><a class="btn ghost" href="tel:'+esc(m.tel.replace(/[^+\d]/g,''))+'">Appeler '+esc(m.tel)+'</a></div></section>'}
  if(far){const m=manager(),msg='Bonjour Sabor Voyage, je souhaite un transfert de '+T.from.name+' à '+T.to.name+' le '+T.date+' à '+T.time+', '+T.n+' passager(s).';
    return '<section class="tcard tfar"><p class="tkick">Trajet longue distance · environ '+k+' km</p><h2>Pour ce trajet, un prix sur mesure</h2><p>Au-delà de cette distance, le prix dépend de l\'itinéraire, des pauses et du véhicule. Notre équipe vous répond en quelques minutes avec un prix ferme.</p><div class="tfar-a"><a class="btn wa" href="'+esc(m.wa)+'?text='+encodeURIComponent(msg)+'" target="_blank" rel="noopener">Écrire à '+esc(m.n)+' sur WhatsApp</a><a class="btn ghost" href="tel:'+esc(m.tel.replace(/[^+\d]/g,''))+'">Appeler '+esc(m.tel)+'</a></div></section>'}
  const vs=SV.fleet.filter(v=>(+v.seats||0)>=T.n&&(+v.min||1)<=T.n&&one(v,t)>0);
  let h='';
  if(air)h+='<section class="tcard"><h2>'+(arr?'Ajoutez votre vol : le chauffeur suit votre arrivée':'Ajoutez votre vol pour partir à la bonne heure')+'</h2><p>'+(arr?'Si l\'avion a du retard, l\'heure de prise en charge s\'adapte. Le chauffeur vous attend avec une pancarte à votre nom.':'Nous vérifions que l\'heure de prise en charge vous laisse le temps d\'enregistrer.')+'</p><label class="tf"><span>Numéro de vol (facultatif)</span><input data-t="flight" placeholder="ex. AT 801" autocapitalize="characters" value="'+esc(T.flight)+'"></label></section>';
  h+='<section class="tcard"><h2>'+(T.trip==='ret'?'Aller-retour':'Aller simple')+' pour '+T.n+' passager'+(T.n>1?'s':'')+'</h2><p>Véhicule privé avec chauffeur. Le prix est fixé maintenant, il ne change pas sur place.</p>';
  if(!vs.length)h+='<p class="tempty">Pour un groupe de cette taille, écrivez-nous sur WhatsApp au '+esc(manager().watel)+' : nous préparons un devis avec plusieurs véhicules.</p>';
  vs.forEach((v,i)=>{
    h+='<article class="tv"><div><h3>'+esc(v.n)+'</h3><p>'+esc(v.u||'')+'</p><p class="tv-m"><span>'+v.seats+' places</span><span>'+v.bags+' valises</span><span>Annulation gratuite</span>'+(isAir(T.from)?'<span>Accueil avec pancarte</span>':'')+'</p></div><div class="tv-p"><b>'+money(total(v))+'</b>'+(T.trip==='ret'?'<small>aller et retour</small>':'')+'<button class="btn" data-veh="'+esc(v.id)+'">Choisir</button></div></article>';
    if(i===0&&T.trip==='one')h+='<div class="tret"><p><b>Ajouter le retour</b>De '+esc(T.to.name)+' à '+esc(T.from.name)+'</p><div class="tret-f"><span class="tb-dt">'+Cal.date('data-t="rdate"',T.rdate||iso(addDays(new Date(T.date+'T12:00'),7)),{min:T.date})+Cal.time('data-t="rtime"',T.rtime)+'</span><button class="btn ghost" data-ret>Ajouter le retour</button></div></div>';
  });
  h+='</section><section class="tcard"><h2>Siège enfant <em>Gratuit</em></h2><p>Pour les bébés et les enfants jusqu\'à 11 ans.</p><div class="k-step tstep"><button type="button" data-seat="-1" aria-label="Un siège de moins">−</button><output>'+T.seat+'</output><button type="button" data-seat="1" aria-label="Un siège de plus">+</button></div></section>';
  return h;
}
function contact(){
  const c=T.c;
  return '<section class="tcard"><p class="tkick">Étape 1 sur 2</p><h2>Vos coordonnées</h2><p>Le chauffeur s\'en sert pour vous joindre si besoin.</p>'+
   '<div class="tgrid"><label class="tf"><span>Prénom</span><input data-c="fn" autocomplete="given-name" value="'+esc(c.fn)+'"></label><label class="tf"><span>Nom</span><input data-c="ln" autocomplete="family-name" value="'+esc(c.ln)+'"></label></div>'+
   '<label class="tf"><span>E-mail</span><input data-c="mail" type="email" autocomplete="email" value="'+esc(c.mail)+'"></label>'+
   '<div class="tf"><span id="tel-l">Téléphone (WhatsApp de préférence)</span><div class="ttel">'+Phone.html({value:c.cc,iso:c.iso})+'<input data-c="tel" type="tel" autocomplete="tel-national" inputmode="tel" placeholder="6 12 34 56 78" aria-labelledby="tel-l" value="'+esc(c.tel)+'"></div></div>'+
   '<p class="tb-err" role="alert" hidden></p><div class="tnav"><button class="btn ghost" data-step="opt">Retour</button><button class="btn" data-step="pay">Continuer vers le paiement</button></div></section>';
}
/* taille du nom sur le panneau : la plus grande qui tient (deux lignes : prénom, nom) */
let fitRO=null;
function fitSigns(root){
  const fit=s=>{const b=s.querySelector('b'),sp=s.querySelector('span');if(!b)return;const r=s.getBoundingClientRect();if(!r.width)return;
    const L=b.innerHTML.split('<br>').map(x=>x.replace(/&[a-z]+;/g,'_')),n=Math.max(6,...L.map(x=>x.length)),ov=s.closest('.ov');
    const w=r.width*(ov?.82:.9),h=r.height*(ov?.62:1);
    b.style.fontSize=Math.max(9,Math.min(ov?h/(L.length*1.08):34,w/(n*.66)))+'px';if(ov&&sp)sp.style.fontSize=Math.max(7,Math.min(r.height*.12,r.width*.072))+'px'};
  const all=[...root.querySelectorAll('[data-fit]')];all.forEach(fit);
  if(window.ResizeObserver){if(fitRO)fitRO.disconnect();fitRO=new ResizeObserver(es=>es.forEach(e=>fit(e.target)));all.forEach(s=>fitRO.observe(s))}
  root.querySelectorAll('.tg-ph img').forEach(i=>{if(!i.complete)i.addEventListener('load',()=>all.forEach(fit),{once:true})});
}
/* « Voici ce que vous verrez » : photo du chauffeur, le nom du client écrit sur le panneau (HTML, jamais dans la photo).
   Photo et position du panneau réglables dans Admin > Réglages ; sans position, le panneau s'affiche sous la photo. */
const GREET_POS={x:38.5,y:51.6,w:21.2,h:16.6};
function greet(done){
  /* la photo du chauffeur avec la pancarte n'existe que pour une arrivée à l'aéroport */
  if(!isAir(T.from))return '';
  const s=SV.site||{},own=!!s.greet,ph=own?K.img(s.greet):'img/accueil-chauffeur-v2.jpg';
  const p=own?s.greetPos:GREET_POS,on=p&&+p.w>0&&+p.h>0;
  const fn=(T.c.fn||'').trim().toUpperCase(),ln=(T.c.ln||'').trim().toUpperCase(),arr=isAir(T.from);
  const lines=fn||ln?[fn,ln].filter(Boolean):['VOTRE NOM'];
  const sign='<div class="tg-sign"'+(on?' style="left:'+(+p.x)+'%;top:'+(+p.y)+'%;width:'+(+p.w)+'%;height:'+(+p.h)+'%"':'')+' data-fit><span>Sabor Voyage</span><b>'+lines.map(esc).join('<br>')+'</b></div>';
  return '<section class="tcard tgreet"><p class="tkick">'+(arr?'À votre arrivée':'Le jour du trajet')+'</p><h2>'+(arr?(done?'On vous attendra à la sortie, avec ce panneau':'On vous attend à la sortie, avec un panneau'):(done?'On vous attendra à la réception, avec ce panneau':'On vous attend à la réception, avec un panneau'))+'</h2>'+
   '<p>'+(arr?'Nous suivons votre vol. S\'il a du retard, le chauffeur vous attend jusqu\'à 1 h, sans frais en plus.':'Le chauffeur arrive à l\'heure prévue. Attente gratuite : 15 minutes.')+'</p>'+
   '<figure class="tg-ph'+(on?' ov':'')+'"'+(on?' style="--cx:'+(+p.x+p.w/2)+';--cy:'+(+p.y+p.h/2)+';--bx:'+(own?0:14)+'"':'')+'><div class="tg-in"><img src="'+ph+'" alt="Chauffeur Sabor Voyage avec un panneau au nom du client" loading="lazy" width="1400" height="1400">'+(on?sign:'')+'</div></figure>'+(on?'':sign)+'</section>';
}
function pay(){
  const t0=total(T.veh),dd=window.Promo?Promo.disc(t0,'transfer',T.pay):0,S=K.split(t0,dd,T.pay),t=S.net,dep=K.split(t0,dd,'dep').dep,amt=S.due;
  if(window.Promo)Promo.attach({kind:'transfer',email:()=>T.c.mail,redraw:()=>page()});
  return greet()+'<section class="tcard"><p class="tkick">Étape 2 sur 2</p><h2>Paiement</h2>'+
   (window.Pay?Pay.methodsHtml():'')+'<fieldset class="k-pay"><legend>Combien payer maintenant</legend><label class="k-opt'+(T.pay==='full'?' on':'')+'"><input type="radio" name="tpay" value="full"'+(T.pay==='full'?' checked':'')+'><span><b>Tout payer maintenant</b><small>'+payAmt(t)+' par carte</small></span></label>'+
   '<label class="k-opt'+(T.pay==='dep'?' on':'')+'"><input type="radio" name="tpay" value="dep"'+(T.pay==='dep'?' checked':'')+'><span><b>Acompte de 30 %</b>'+K.splitTxt(dep,t-dep,'au chauffeur')+'</span></label></fieldset>'+curNote()+(window.Promo?Promo.html('transfer',T.pay):'')+(dd?'<p class="trow"><span>Total</span><span>'+payAmt(t0)+'</span></p><p class="trow"><span>Remise (code promo)</span><span>−'+payAmt(dd)+'</span></p><p class="trow tot"><span>Nouveau total</span><span>'+payAmt(t)+'</span></p>':'')+K.dueBox(S,'k-duebox tduebox','Reste à payer au chauffeur')+
   '<ul class="tck"><li><b>Page sécurisée Payzone</b>vous saisissez votre carte sur la page de paiement Payzone, pas sur notre site</li><li><b>Code de votre banque</b>chaque paiement est validé par 3-D Secure</li><li><b>Visa, Mastercard et cartes marocaines CMI</b></li></ul>'+
   '<p class="tfine">Modification ou annulation possible jusqu\'à 48 h avant la prise en charge. Plus tard, le montant payé reste acquis à l\'agence.</p>'+
   '<label class="tok"><input type="checkbox" data-ok'+(T.ok?' checked':'')+'><span>J\'ai lu et j\'accepte les <a href="/conditions" data-cgv>conditions générales de vente</a>.</span></label>'+'<p class="k-cd"><a href="/conditions/transfert">Conditions de ce service</a></p>'+
   '<p class="tb-err" role="alert" hidden></p><div class="tnav"><button class="btn ghost" data-step="contact">Retour</button><button class="btn" data-step="done">Réserver et payer '+payAmt(amt)+'</button></div></section>';
}
/* Les 3 étapes du transfert (accueil + page de réservation) */
const SI=d=>'<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'+d+'</svg>';
const STEPS=[
 [SI('<rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="M9.5 12.2l1.8 1.8 3.4-3.6M10.5 18.5h3"/>'),'Réservez en ligne','Recevez votre confirmation tout de suite, par e-mail et WhatsApp.','Pensez à indiquer votre numéro de vol : nous le suivons.'],
 [SI('<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.6 1.6M9.5 2.5h5"/>'),'Retrouvez votre chauffeur','En cas de retard, il vous attend jusqu\'à une heure, sans frais supplémentaires.'],
 [SI('<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="14" width="4" height="6" rx="1.5"/><rect x="17" y="14" width="4" height="6" rx="1.5"/><path d="M19 20c0 1.2-1.6 1.8-4 1.8"/>'),'Service 24h/24, 7j/7','Une équipe joignable à toute heure, avant et pendant votre trajet.']];
function steps(c){return '<ol class="tsteps'+(c?' c':'')+'">'+STEPS.map((x,i)=>'<li><span class="ti">'+x[0]+'</span><span><b>'+x[1]+'</b><small>'+x[2]+'</small>'+(x[3]?'<small class="tnote">'+x[3]+'</small>':'')+'</span></li>').join('')+'</ol>'}
function page(){
  const V=document.getElementById('view');
  const ready=T.from&&T.to;
  if(!ready)T.step='opt';
  if(T.step!=='opt'&&!T.veh)T.step='opt';
  const wait=ready&&road()||(ready&&T.pend===tripKey());
  /* si la page se reconstruit (données reçues) pendant que le client écrit : on garde le texte et le focus */
  const keep={};V.querySelectorAll('.tp-bar [data-ac]').forEach(i=>{if(i.value&&!T[i.dataset.ac])keep[i.dataset.ac]={v:i.value,f:document.activeElement===i,s:i.selectionStart}});
  V.innerHTML='<div class="wrap tp"><div class="crumb"><a href="/">Accueil</a> / '+(T.kind==='air'?'Transfert aéroport':'Transfert ville')+'</div>'+
   (T.step==='opt'?'<div class="tp-bar" id="tp-bar"></div>':'')+
   (ready&&wait?'<div class="tcard thint"><h2>Calcul de l\'itinéraire…</h2><p>Nous mesurons la distance par la route pour vous donner le prix exact.</p></div>':ready&&T.step==='opt'&&leadErr()?'<div class="tcard thint">'+lateHTML(leadErr())+'</div>':ready?'<div class="dgrid"><div class="tmain">'+(T.step==='opt'?options():T.step==='contact'?contact():T.step==='pay'?pay():'')+'</div><aside class="tside">'+journey()+'</aside></div>'
     :'<div class="tcard thint"><h2>Où allez-vous ?</h2><p>Indiquez le départ et la destination : les prix par véhicule s\'affichent tout de suite. Aéroports, gares, hôtels et riads de tout le Maroc.</p></div>')+'</div>';
  const b=document.getElementById('tp-bar');if(b)mount(b);
  for(const k in keep){const i=V.querySelector('.tp-bar [data-ac='+k+']');if(i&&!i.value){i.value=keep[k].v;if(keep[k].f){i.focus();try{i.setSelectionRange(keep[k].s,keep[k].s)}catch(e){}}i.dispatchEvent(new Event('input',{bubbles:true}))}}
  fitSigns(V);
  if(ready&&window.Route){const {k,m}=trip();V.querySelectorAll('[data-route]').forEach(el=>Route.mount(el,T.from,T.to,{time:dur(m),km:k+' km'}))}
}
const V=document.getElementById('view');
V.addEventListener('input',e=>{
  const t=e.target;if(!t.closest('.wrap.tp'))return;
  if(t.dataset.t)T[t.dataset.t]=t.value;
  if(t.dataset.c){T.c[t.dataset.c]=t.value;if(t.dataset.iso)T.c.iso=t.dataset.iso}
});
V.addEventListener('change',e=>{
  const t=e.target;if(!t.closest('.wrap.tp'))return;
  if(t.name==='tpay'){T.pay=t.value;page()}
  if(t.dataset.ok!=null)T.ok=t.checked;
});
V.addEventListener('click',e=>{
  if(!e.target.closest('.wrap.tp'))return;
  const err=t=>{const x=V.querySelector('.tmain .tb-err');if(x){x.textContent=t;x.hidden=!t}if(t&&window.Stats)Stats.err(t,{k:'tr',i:T.veh?T.veh.id:'',u:'',x:T.step})};
  const s=e.target.closest('[data-seat]');if(s){T.seat=Math.max(0,Math.min(4,T.seat+ +s.dataset.seat));s.parentNode.querySelector('output').textContent=T.seat;return}
  if(e.target.closest('[data-ret]')){
    T.rdate=V.querySelector('[data-t=rdate]').value;T.rtime=V.querySelector('[data-t=rtime]').value;
    if(!T.rdate||(T.rdate+T.rtime)<=(T.date+T.time)){T.rdate='';return}
    T.trip='ret';page();return}
  const v=e.target.closest('[data-veh]');if(v){T.veh=SV.fleet.find(x=>x.id===v.dataset.veh);T.step='contact';if(window.Stats&&T.veh){Stats.bo('tr',T.veh.id);Stats.step('contact')}page();scrollTo(0,0);return}
  const st=e.target.closest('[data-step]');if(!st)return;
  const to=st.dataset.step;
  if(T.step==='contact'&&to==='pay'){const c=T.c;
    if(!c.fn.trim()||!c.ln.trim()){err('Indiquez votre prénom et votre nom.');return}
    if(!/^\S+@\S+\.\S+$/.test(c.mail.trim())){err('Vérifiez l\'adresse e-mail.');return}
    {const pb=window.Phone?Phone.problem(c.iso||'MA',c.tel,c.cc||'+212'):(c.tel.replace(/\D/g,'').length<6?'Indiquez un numéro de téléphone.':'');if(pb){err(pb);return}}}
  if(T.step==='pay'&&to==='done'){
    if(!T.ok){err('Cochez la case des conditions générales pour continuer.');K.needOk();return}
    if(window.Promo&&Promo.unapplied()){err('Appliquez votre code promo, ou videz le champ.');return}
    if(window.Promo&&Promo.blocked(T.pay)){err('Ce code n\'est valable que si vous payez tout maintenant. Choisissez « Tout payer maintenant ».');return}
    const lab=st.textContent,pl=l=>({id:l.id,name:l.name,city:l.city,type:l.type,lat:l.lat,lng:l.lng}),c=T.c,btn=st;
    btn.disabled=true;btn.textContent='Redirection vers le paiement sécurisé…';
    window.Stats&&Stats.step('go');
    Pay.start((window.Stats||{pay:x=>x}).pay({kind:'transfer',tkind:T.kind,from:pl(T.from),to:pl(T.to),d:T.date,t:T.time,trip:T.trip,rd:T.rdate,rt:T.rtime,n:T.n,vehicle:T.veh.id,flight:T.flight,seat:T.seat,pay:T.pay,expect:K.split(total(T.veh),window.Promo?Promo.disc(total(T.veh),'transfer',T.pay):0,T.pay).net,expect_due:K.split(total(T.veh),window.Promo?Promo.disc(total(T.veh),'transfer',T.pay):0,T.pay).due,promo:window.Promo?Promo.code('transfer'):'',
      customer:{name:(c.fn+' '+c.ln).trim(),email:c.mail.trim(),phone:((c.cc||'')+' '+c.tel).trim()},accepted:true,lang:window.I18N?I18N.L:'fr',el:Date.now()-(T.t0||Date.now()),website:''}))
     .then(r=>{if(!r.ok){btn.disabled=false;btn.textContent=lab;err(Pay.errText(r))}});
    return}
  if(to==='pay'){T.t0=Date.now();window.Stats&&Stats.step('pay')}
  T.step=to;page();scrollTo(0,0);
});
addEventListener('sv:data',()=>{if(T.veh)T.veh=SV.fleet.find(x=>x.id===T.veh.id)||null});
/* photo d'accueil (celle de l'admin si elle existe) pour la carte « Arriver » de l'accueil */
function greetPhoto(){const s=SV.site||{},own=!!s.greet;return {src:own?K.img(s.greet):'img/accueil-chauffeur-v2.jpg',pos:own?s.greetPos:GREET_POS}}
window.Transfer={mount,page,steps,greetPhoto,state:T,conf,one,manager,bands};
})();
