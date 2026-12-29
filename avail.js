/* Disponibilité d'un logement : calendrier libre / occupé, lu sur le serveur à l'ouverture
   (iCal Airbnb, Booking et autres + calendrier du site + réservations en cours). Sert de première étape de la réservation.
   Avail.view(host,B,done) dessine dans host ; done() passe à l'étape suivante avec B.a et B.b remplis. */
(function(){
const L=(window.I18N&&I18N.L)||'fr';
const TAG={fr:'fr-FR',en:'en-GB',es:'es-ES',ar:'ar-MA-u-nu-latn',de:'de-DE',ru:'ru-RU',zh:'zh-CN',ja:'ja-JP',ko:'ko-KR'}[L]||'fr-FR';
const pad=n=>String(n).padStart(2,'0');
const iso=d=>d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate());
const parse=s=>{const [y,m,d]=s.split('-').map(Number);return new Date(y,m-1,d,12)};
const add=(s,n)=>{const d=parse(s);d.setDate(d.getDate()+n);return iso(d)};
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const fMonth=new Intl.DateTimeFormat(TAG,{month:'long',year:'numeric'}),fLong=new Intl.DateTimeFormat(TAG,{weekday:'long',day:'numeric',month:'long',year:'numeric'}),fShort=new Intl.DateTimeFormat(TAG,{day:'numeric',month:'short'}),fDay=new Intl.DateTimeFormat(TAG,{weekday:'long',day:'numeric',month:'long'});
const wd=[...Array(7)].map((_,i)=>new Intl.DateTimeFormat(TAG,{weekday:L==='ar'?'narrow':'short'}).format(new Date(2024,0,1+i,12)).replace(/\.$/,'').slice(0,3));
const MONTHS=12,CACHE={};
const WD={fr:['libre','occupé'],en:['free','unavailable'],es:['libre','ocupado'],ar:['متاح','محجوز'],de:['frei','belegt'],ru:['свободно','занято'],zh:['可订','已订'],ja:['空室','満室'],ko:['예약 가능','예약 불가']}[L]||['libre','occupé'];
function load(acc,unit,fallback){
  const k=acc+'--'+unit,api=window.SV_API||'';
  const now=Date.now();
  return fetch(api+'/api/avail?acc='+encodeURIComponent(acc)+'&unit='+encodeURIComponent(unit),{credentials:'omit',cache:'no-store'})
    .then(r=>r.ok?r.json():Promise.reject()).then(d=>{if(!d||!Array.isArray(d.blocks))throw 0;d.live=true;d.t=now;CACHE[k]=d;return d})
    .catch(()=>CACHE[k]||{blocks:fallback(),live:false,age:null,linked:[]});
}
/* prix d'une nuit de l'appartement u (résidence r) */
const pxDoc=(r,u)=>(SV.px||{})[r.id+'--'+u.id]||{};
const nightP=(r,u,d)=>{const p=window.PX&&+u.p?PX.night(pxDoc(r,u),+u.p,d).p:+u.p||0;return window.Flash&&p>0?Flash.night(r.id,u.id,p,d):p};   /* nuit remisée si une offre flash couvre ce jour */
const taken=(L,d)=>L.some(k=>k.a<=d&&d<k.b);
/* Règle de l'appartement (admin) : avance minimum, date d'ouverture, mois d'avance. Même calcul que acc_window() du serveur, à l'heure du Maroc ;
   le serveur renvoie aussi first/last avec le calendrier et refuse toute arrivée hors règle. */
function win(u){
  const P={};new Intl.DateTimeFormat('en-CA',{timeZone:'Africa/Casablanca',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',hourCycle:'h23'}).formatToParts(new Date()).forEach(x=>P[x.type]=x.value);
  const t=P.year+'-'+P.month+'-'+P.day,cut=+u.cut>0&&+u.cut<24?+u.cut:24;let lead=Math.max(0,Math.min(30,+u.lead||0));
  if(!lead&&+P.hour>=cut)lead=1;
  let first=add(t,lead);if(u.from&&u.from>first)first=u.from;
  let last=null;if(+u.ahead>0){const d=parse(t);d.setMonth(d.getMonth()+Math.min(24,+u.ahead));last=iso(d)}
  return {first,last};
}
const IN={fr:'en ',en:'in ',es:'en ',ar:'في ',de:'im ',ru:'',zh:'',ja:'',ko:''}[L]??'en ';
/* « À partir de » : la nuit LIBRE la moins chère du mois en cours, ou du premier mois où il reste une nuit libre.
   p = prix, base = prix habituel du même appartement, pct = remise réelle sur ce prix (0 s'il n'y en a pas), mo = « en décembre ». */
function from(r,only){
  const today=iso(new Date()),t=new Date();let y=t.getFullYear(),m=t.getMonth();
  const U=(only?[only]:r.units||[]).filter(u=>+u.p>0);
  for(let i=0;i<MONTHS&&U.length;i++){
    const n=new Date(y,m+1,0).getDate();let w=null;
    for(const u of U){const bl=((SV.cal||{})[r.id+'--'+u.id]||{}).blocks||[],base=+u.p;
      const ru=win(u);for(let d=1;d<=n;d++){const s=y+'-'+pad(m+1)+'-'+pad(d);if(s<today||s<ru.first||(ru.last&&s>ru.last)||taken(bl,s))continue;const p=nightP(r,u,s);
        if(p>0&&(!w||p<w.p||(p===w.p&&base>w.base)))w={p,base}}}
    if(w)return {p:w.p,base:w.base,pct:w.p<w.base?Math.max(1,Math.round((1-w.p/w.base)*100)):0,mo:IN+new Intl.DateTimeFormat(TAG,{month:'long'}).format(new Date(y,m,1,12))};
    if(++m>11){m=0;y++}
  }
  const b=U.length?Math.min(...U.map(u=>+u.p)):0;return {p:b,base:b,pct:0,mo:''};
}
/* prix court dans la case d'un jour, dans la monnaie choisie */
const cell=p=>{const C=window.CUR;return C&&C.on()?C.conv(p,C.cur):Math.round(p).toLocaleString(TAG)};
/* offre du mois : le prix le plus bas, s'il est sous le prix habituel (prix de base, ou prix le plus courant du mois) */
function offer(P,base){
  if(!P.length)return null;
  const min=Math.min(...P),q={};let mode=0;P.forEach(p=>{q[p]=(q[p]||0)+1;if(!mode||q[p]>q[mode])mode=p});
  const all=P.every(p=>p===min);
  return {min,all,on:min<base||min<mode};
}
function view(host,B,done){
  const it=B.item,today=iso(new Date());
  let busy=[],info=null,a=B.a0||'',b=B.b0||'',phase=a&&!b?'b':'a',seq=0,W=win(B.unit);
  const nightBusy=d=>taken(busy,d);
  const open=d=>d>=W.first&&(!W.last||d<=W.last);   // jour d'arrivée ouvert par la règle de l'appartement
  const limit=()=>{if(!a)return '';for(let i=0,d=a;i<400;i++,d=add(d,1))if(nightBusy(d)&&d>a)return d;return ''};
  const price=()=>window.PX&&B.unit.p?(window.Flash?Flash.stay(it.id,B.unit.id,pxDoc(it,B.unit),B.unit.p,a,b,B.n):PX.stay(pxDoc(it,B.unit),B.unit.p,a,b)):null;
  /* le calendrier est dessiné une fois par appartement ; un clic ne change que l'état des cases (paint) */
  function draw(){
    let months='',deals=false;const t0=new Date();let y=t0.getFullYear(),m=t0.getMonth();
    for(let i=0;i<MONTHS;i++){
      const first=new Date(y,m,1,12),n=new Date(y,m+1,0).getDate();
      /* mois en cours : on commence à la semaine d'aujourd'hui */
      const d0=i?1:Math.max(1,t0.getDate()-(t0.getDay()+6)%7),lead=i||d0===1?(first.getDay()+6)%7:0;
      const D=[];for(let d=d0;d<=n;d++){const s=y+'-'+pad(m+1)+'-'+pad(d),oc=nightBusy(s);D.push({d,s,oc,op:open(s),p:info&&!oc&&open(s)?nightP(it,B.unit,s):0})}
      const of=offer(D.filter(x=>x.p>0).map(x=>x.p),+B.unit.p);if(of&&of.on)deals=true;
      let g='';for(let q=0;q<lead;q++)g+='<span></span>';
      for(const x of D){
        const deal=of&&of.on&&!of.all&&x.p===of.min;
        g+='<button type="button" class="cal-d av'+(x.oc?' busy':x.op?' free':'')+(x.s===today?' now':'')+(deal?' deal':'')+'" data-d="'+x.s+'" aria-label="'+
          esc(fLong.format(parse(x.s))+(x.oc?', '+WD[1]:x.op?', '+WD[0]+(x.p?', '+K.money(x.p)+(deal?', Sabor Special Offers':''):''):''))+'"><span>'+x.d+'</span><small>'+(x.p?esc(cell(x.p)):'')+'</small></button>';
      }
      months+='<section class="cal-m"><h3><span>'+esc(fMonth.format(first))+'</span>'+(of?'<em'+(of.on?' class="on"':'')+'><span>dès</span> <b>'+esc(K.money(of.min))+'</b></em>':'')+'</h3><div class="cal-g">'+g+'</div></section>';
      if(++m>11){m=0;y++}
    }
    const src=info&&info.linked&&info.linked.length;
    let sync='';
    if(info&&info.live){const mn=info.age==null?null:Math.max(1,Math.round(info.age/60));
      sync='<p class="av-sync"><i aria-hidden="true"></i><span>'+(src?'Synchronisé avec Airbnb et Booking':'Calendrier à jour')+'</span>'+(mn!=null&&mn<600?' · <span>mis à jour il y a</span> <span>'+mn+'</span> <span>'+(mn>1?'minutes':'minute')+'</span>':'')+'</p>'}
    else if(info)sync='<p class="av-sync off"><span>Calendrier indisponible, réessayez dans un instant.</span></p>';
    const conv=window.CUR&&CUR.on();
    host.innerHTML='<p class="k-kick">Disponibilité</p><h2 id="k-bk-h">'+esc(it.name)+'</h2>'+
     (it.units.length>1?'<label class="k-f" for="av-u"><span>Appartement</span><select id="av-u">'+it.units.map((u,i)=>'<option value="'+i+'"'+(u===B.unit?' selected':'')+'>'+esc(u.n)+(u.p?' · '+K.money(from(it,u).p)+' / nuit':'')+'</option>').join('')+'</select></label>':'')+
     '<div class="av-leg"><span class="av-k free"></span><span>Libre</span><span class="av-k busy"></span><span>Occupé</span>'+(deals?'<span class="av-k deal"></span><span class="notranslate">Sabor Special Offers</span>':'')+'</div>'+
     (B.unit.p?'<p class="av-pn">'+(conv?'Prix par nuit, conversion indicative':'Prix par nuit, en MAD')+'</p>':'')+
     '<div class="av-wd" aria-hidden="true">'+wd.map(x=>'<span>'+esc(x)+'</span>').join('')+'</div>'+
     '<div class="av-sc'+(info?'':' wait')+'">'+months+'</div>'+
     (W.first>today?'<p class="av-lead"><span>Première arrivée possible :</span> <b>'+esc(fDay.format(parse(W.first)))+'</b>. <span>Plus tôt, écrivez-nous sur WhatsApp.</span></p>':'')+sync+
     '<p class="av-sum" aria-live="polite"></p><button class="k-go" data-av-go>Continuer</button>';
    const sc=host.querySelector('.av-sc');
    const go=a&&sc.querySelector('[data-d="'+a+'"]');if(go)sc.scrollTop=Math.max(0,go.closest('.cal-m').offsetTop-sc.offsetTop);
    paint();
  }
  function paint(){
    const lim=limit(),ok=d=>d>=today&&(phase==='b'&&a&&d>a?(!lim||d<=lim):open(d)&&!nightBusy(d));
    host.querySelectorAll('.cal-d.av').forEach(e=>{const s=e.dataset.d,c=e.classList,can=ok(s);
      const A=!!a&&s===a,Z=!!b&&s===b;c.toggle('off',!can&&!A&&!Z);if(can)e.removeAttribute('aria-disabled');else e.setAttribute('aria-disabled','true');
      c.toggle('sel',A||Z);c.toggle('a',A);c.toggle('has',A&&!!b);c.toggle('b',Z);c.toggle('mid',!!(a&&b&&s>a&&s<b));
      if(A||Z)e.setAttribute('aria-pressed','true');else e.removeAttribute('aria-pressed')});
    const n=a&&b?Math.round((parse(b)-parse(a))/864e5):0,st=a&&b?price():null;
    host.querySelector('.av-sum').innerHTML=!a?'<span>Choisissez votre arrivée</span>':!b?'<span>Choisissez votre départ</span>':'<span>'+esc(fShort.format(parse(a)))+' → '+esc(fShort.format(parse(b)))+'</span> · <span>'+n+'</span> <span>'+(n>1?'nuits':'nuit')+'</span>'+(st?' · '+(st.flash?'<s class="av-was">'+K.payAmt(st.normal)+'</s> ':'')+'<b>'+K.payAmt(st.total)+'</b>':'')+(window.Flash&&st?Flash.notes(it.id,B.unit.id,a,b,B.n).map(x=>'<small class="av-fn">'+esc(x.t)+'</small>').join(''):'');
    host.querySelector('[data-av-go]').disabled=!(a&&b);
  }
  function fetchUnit(){
    const my=++seq;info=null;busy=[];W=win(B.unit);draw();
    load(it.id,B.unit.id,()=>((SV.cal||{})[it.id+'--'+B.unit.id]||{}).blocks||[]).then(d=>{if(my!==seq)return;info=d;busy=d.blocks;if(d.first)W={first:d.first,last:d.last||null};
      if(a&&!open(a)){a='';b='';phase='a'}
      /* des dates déjà choisies qui viennent d'être prises : on repart de zéro */
      if(a&&b&&busy.some(k=>k.a<b&&a<k.b)){a='';b='';phase='a'}draw()});
  }
  host.onclick=e=>{
    const d=e.target.closest('.cal-d.av');
    if(d){const s=d.dataset.d;if(d.getAttribute('aria-disabled')==='true')return;
      if(phase==='b'&&a&&s>a){b=s;phase='a'}else{a=s;b='';phase='b'}paint();return}
    if(e.target.closest('[data-av-go]')&&a&&b){B.a=a;B.b=b;done()}
  };
  host.onchange=e=>{if(e.target.id==='av-u'){B.unit=B.item.units[+e.target.value];a='';b='';phase='a';fetchUnit();const u=host.querySelector('#av-u');if(u)u.focus()}};
  fetchUnit();
}
window.Avail={view,from};
})();
