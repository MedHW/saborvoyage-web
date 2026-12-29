/* Disponibilité : pour chaque appartement, combien de temps à l'avance un client peut réserver, jusqu'à quand, et à partir de quelle date.
   La règle vit dans l'appartement (champs lead, cut, from, ahead) ; le serveur la nettoie (acc_rule_clean) et l'applique (acc_window, booking.php),
   le calendrier du site aussi (avail.js). Ici : un calendrier par mois à gauche, les réglages à droite. Toucher un jour ouvre l'appartement à cette date. */
(function(){
const S=window.Store,{esc,iso}=K,SV=()=>window.SV,root=document.getElementById('adm');
const LOC={fr:'fr-FR',en:'en-GB',es:'es-ES'}[(window.ADM&&ADM.L)||'fr']||'fr-FR';
const fLong=new Intl.DateTimeFormat(LOC,{weekday:'long',day:'numeric',month:'long'}),fMed=new Intl.DateTimeFormat(LOC,{day:'numeric',month:'short',year:'numeric'}),fMon=new Intl.DateTimeFormat(LOC,{month:'long',year:'numeric'});
const LEADS=[[0,'Le jour même'],[1,'1 jour avant'],[2,'2 jours avant'],[3,'3 jours avant'],[5,'5 jours avant'],[7,'1 semaine avant'],[14,'2 semaines avant']];
const CUTS=[[12,'12:00'],[15,'15:00'],[18,'18:00'],[21,'21:00'],[24,'Sans heure limite']];
const AHEAD=[[0,'Sans limite'],[3,'3 mois'],[6,'6 mois'],[12,'12 mois'],[18,'18 mois']];
const D={key:'',m:'',r:null,all:false,busy:false};
const pad=n=>String(n).padStart(2,'0');
const parse=s=>{const [y,m,d]=s.split('-').map(Number);return new Date(y,m-1,d,12)};
const add=(s,n)=>{const d=parse(s);d.setDate(d.getDate()+n);return iso(d)};
const cap=t=>t.charAt(0).toUpperCase()+t.slice(1);
/* aujourd'hui et l'heure qu'il est au Maroc : la règle se compte à l'heure du Maroc, comme sur le serveur */
function ma(){const P={};new Intl.DateTimeFormat('en-CA',{timeZone:'Africa/Casablanca',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',hourCycle:'h23'}).formatToParts(new Date()).forEach(x=>P[x.type]=x.value);return {t:P.year+'-'+P.month+'-'+P.day,h:+P.hour}}
function units(){const o=[];SV().acc.forEach(r=>(r.units||[]).forEach(u=>o.push({r,u,key:r.id+'--'+u.id})));return o}
const cur=()=>{const L=units();return L.find(x=>x.key===D.key)||L[0]||null};
const ruleOf=u=>({lead:Math.max(0,Math.min(30,+u.lead||0)),cut:+u.cut>0&&+u.cut<24?+u.cut:24,from:/^\d{4}-\d\d-\d\d$/.test(u.from||'')?u.from:'',ahead:Math.max(0,Math.min(24,+u.ahead||0))});
const same=(a,b)=>a.lead===b.lead&&(a.lead||a.cut===b.cut)&&a.from===b.from&&a.ahead===b.ahead;
function win(r){const n=ma();let lead=r.lead;if(!lead&&n.h>=r.cut)lead=1;
  let first=add(n.t,lead);const open=!!r.from&&r.from>first;if(open)first=r.from;
  let last=null;if(r.ahead){const d=parse(n.t);d.setMonth(d.getMonth()+r.ahead);last=iso(d)}
  return {first,last,open,today:n.t}}
const taken=(key,s)=>(((SV().cal||{})[key]||{}).blocks||[]).some(k=>k.a<=s&&s<k.b);
function toast(t){const e=root.querySelector('.sv-toast');if(!e)return;e.textContent=t;e.hidden=false;clearTimeout(toast.t);toast.t=setTimeout(()=>e.hidden=true,3800)}
/* l'enregistrement redessine la page un instant après (store-api) : le message s'affiche ensuite, pour ne pas être effacé */
const settle=()=>new Promise(r=>setTimeout(r,80));
const withOwn=(L,v,f)=>L.some(x=>x[0]===v)?L:[...L,[v,f(v)]].sort((a,b)=>a[0]-b[0]);
const chips=(L,v,f)=>'<div class="dp-seg" role="group">'+L.map(x=>'<button type="button" class="dp-chip" data-dp="'+f+'" data-v="'+x[0]+'" aria-pressed="'+(x[0]===v)+'">'+esc(x[1])+'</button>').join('')+'</div>';

function grid(c,r,w){
  const [y,m]=D.m.split('-').map(Number),first=new Date(y,m-1,1,12),n=new Date(y,m,0).getDate(),off=(first.getDay()+6)%7;
  let g='<span></span>'.repeat(off),open=0;
  for(let d=1;d<=n;d++){const s=D.m+'-'+pad(d),past=s<w.today,no=!past&&(s<w.first||(w.last&&s>w.last)),bz=!past&&!no&&taken(c.key,s),fst=s===w.first&&!bz;
    if(!past&&!no&&!bz)open++;
    if(past){g+='<span class="dp-d past"><b>'+d+'</b></span>';continue}
    g+='<button type="button" class="dp-d '+(no?'no':bz?'busy':fst?'first open':'open')+(r.from===s?' flag':'')+'" data-dp="day" data-d="'+s+'" aria-label="'+esc(fLong.format(parse(s)))+'"><b>'+d+'</b><small>'+(no?'':bz?'Occupé':fst?'1re arrivée':'Libre')+'</small></button>'}
  return {n,open,html:'<div class="dp-wk" aria-hidden="true">'+['lun','mar','mer','jeu','ven','sam','dim'].map(x=>'<span>'+x+'</span>').join('')+'</div><div class="dp-gr">'+g+'</div>'};
}
function view(){
  const L=units();
  if(!L.length)return '<div class="sv-head"><h2>Disponibilité</h2></div><p class="sv-empty">Ajoutez d\'abord un logement.</p>';
  if(!D.key||!L.some(x=>x.key===D.key)){D.key=L[0].key;D.r=null}
  const c=cur();if(!D.r)D.r=ruleOf(c.u);
  const r=D.r,w=win(r),saved=ruleOf(c.u),dirty=!same(r,saved);
  if(!D.m)D.m=w.first.slice(0,7);
  const G=grid(c,r,w),[y,m]=D.m.split('-').map(Number),isNow=D.m===w.today.slice(0,7);
  const opts=SV().acc.filter(a=>(a.units||[]).length).map(a=>'<optgroup label="'+esc(a.name)+'">'+a.units.map(x=>'<option value="'+esc(a.id+'--'+x.id)+'"'+((a.id+'--'+x.id)===D.key?' selected':'')+'>'+esc(x.n||'Appartement')+'</option>').join('')+'</optgroup>').join('');
  return '<div class="dp"><div class="dp-main">'+
   '<div class="sv-head"><h2>Disponibilité</h2></div><p class="dp-lead">Combien de temps à l\'avance chaque appartement se réserve, et à partir de quand.</p>'+
   '<select class="dp-pick" data-dp="unit" aria-label="Appartement">'+opts+'</select>'+
   '<div class="dp-bar"><button type="button" class="dp-nv" data-dp="prev" aria-label="Mois précédent"'+(isNow?' disabled':'')+'>‹</button><h3>'+esc(cap(fMon.format(new Date(y,m-1,1,12))))+'</h3><button type="button" class="dp-nv" data-dp="next" aria-label="Mois suivant">›</button><button type="button" class="dp-nv t" data-dp="today">Aujourd\'hui</button></div>'+
   '<section class="dp-card dp-cal">'+G.html+'</section>'+
   '<div class="dp-leg"><span><i class="l-open"></i>Libre</span><span><i class="l-no"></i>Hors délai</span><span><i class="l-busy"></i>Occupé</span><p>Touchez un jour pour ouvrir l\'appartement à partir de cette date.</p></div></div>'+
   '<div class="dp-side">'+
   '<section class="dp-card"><h3>Délai minimum</h3>'+chips(withOwn(LEADS,r.lead,v=>v+' jours avant'),r.lead,'lead')+(r.lead?'':'<div class="dp-sub"><label for="dp-cut">Le jour même jusqu\'à</label><select id="dp-cut" data-dp="cut">'+CUTS.map(x=>'<option value="'+x[0]+'"'+(x[0]===r.cut?' selected':'')+'>'+x[1]+'</option>').join('')+'</select></div>')+'</section>'+
   '<section class="dp-card"><h3>Jusqu\'à quand peut-on réserver</h3>'+chips(withOwn(AHEAD,r.ahead,v=>v+' mois'),r.ahead,'ahead')+'</section>'+
   '<section class="dp-card"><div class="dp-hd"><h3>Disponible à partir du</h3>'+(r.from?'<span class="dp-pill w">'+esc(fMed.format(parse(r.from)))+'</span>':'<span class="dp-pill">Déjà disponible</span>')+'</div>'+
     (r.from?'<div class="dp-dt"><input type="date" id="dp-from" data-dp="from" min="'+w.today+'" value="'+esc(r.from)+'" aria-label="Choisir une date"><button type="button" class="dp-lnk" data-dp="from-del">Retirer la date</button></div>':'<p class="dp-hint">Sans date : l\'appartement accepte déjà les arrivées.</p>')+'</section>'+
   '<section class="dp-card dp-res"><h3>Résultat</h3><dl><div><dt>Première arrivée</dt><dd>'+(w.first===w.today?'Aujourd\'hui':esc(cap(fLong.format(parse(w.first)))))+'</dd></div>'+
     '<div><dt>Réservation la plus lointaine</dt><dd>'+(w.last?esc(fMed.format(parse(w.last))):'Sans limite')+'</dd></div>'+
     '<div><dt>Jours ouverts ce mois-ci</dt><dd><span>'+G.open+'</span> <span>sur</span> <span>'+G.n+'</span></dd></div></dl>'+
     '<div class="dp-msg"><span>Message au client</span>'+(w.first>w.today?'<q><span>Première arrivée possible :</span> <b>'+esc(fLong.format(parse(w.first)))+'</b>. <span>Plus tôt, écrivez-nous sur WhatsApp.</span></q>':'<q><span>Aucun : on peut encore réserver aujourd\'hui pour ce soir.</span></q>')+'</div></section>'+
   '<div class="dp-act"><button type="button" class="dp-btn" data-dp="save"'+(dirty&&!D.busy?'':' disabled')+'>Enregistrer</button>'+
     '<button type="button" class="dp-btn gh" data-dp="all"'+(D.busy?' disabled':'')+'>'+(D.all?'Confirmer : tous les appartements':'Appliquer à tous les appartements')+'</button></div></div></div>';
}
function paint(keep){const e=root.querySelector('.dp'),id=keep&&document.activeElement&&document.activeElement.id;if(!e)return;e.outerHTML=view();if(id){const f=document.getElementById(id);if(f)f.focus()}}
/* la règle va dans la fiche de la résidence, sans toucher au reste ; le serveur la nettoie encore */
function docWith(res,pick,r){const d=JSON.parse(JSON.stringify(res));delete d.id;delete d.from;
  d.units.forEach(u=>{if(!pick(u))return;delete u.lead;delete u.cut;delete u.from;delete u.ahead;
    if(r.lead)u.lead=r.lead;else if(r.cut<24)u.cut=r.cut;if(r.from)u.from=r.from;if(r.ahead)u.ahead=r.ahead});return d}
root.addEventListener('click',async e=>{
  const b=e.target.closest('[data-dp]');if(!b||!root.querySelector('.dp')||b.tagName==='SELECT'||b.tagName==='INPUT')return;
  const a=b.dataset.dp,r=D.r,c=cur();if(a!=='all')D.all=false;
  if(a==='lead'||a==='ahead')r[a]=+b.dataset.v;
  else if(a==='day'){const s=b.dataset.d;r.from=r.from===s||s<=ma().t?'':s}
  else if(a==='from-del')r.from='';
  else if(a==='prev'||a==='next'){const [y,m]=D.m.split('-').map(Number),d=new Date(y,m-1+(a==='next'?1:-1),1);D.m=d.getFullYear()+'-'+pad(d.getMonth()+1)}
  else if(a==='today')D.m=ma().t.slice(0,7);
  else if(a==='save'){D.busy=true;paint();const ok=await S.save('acc',c.r.id,docWith(c.r,u=>u.id===c.u.id,r));await settle();D.busy=false;if(ok)D.r=null;paint();toast(ok?'Règle enregistrée. Le site est à jour.':'Échec de l\'enregistrement.');return}
  else if(a==='all'){if(!D.all){D.all=true;paint();return}
    D.all=false;D.busy=true;paint();let ok=true;for(const res of SV().acc.filter(x=>(x.units||[]).length))ok=await S.save('acc',res.id,docWith(res,()=>true,r))&&ok;
    await settle();D.busy=false;if(ok)D.r=null;paint();toast(ok?'Règle appliquée à tous les appartements.':'Échec de l\'enregistrement.');return}
  paint();
});
root.addEventListener('change',e=>{
  const t=e.target;if(!t.dataset||!t.dataset.dp||!root.querySelector('.dp'))return;D.all=false;
  if(t.dataset.dp==='unit'){D.key=t.value;D.r=null;D.m=''}
  else if(t.dataset.dp==='cut')D.r.cut=+t.value;
  else if(t.dataset.dp==='from'){D.r.from=t.value>ma().t?t.value:'';if(D.r.from)D.m=D.r.from.slice(0,7)}
  paint(true);
});
window.DSP={view};
})();
