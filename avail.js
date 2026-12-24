/* Disponibilité d'un logement : calendrier libre / occupé, lu sur le serveur à l'ouverture
   (iCal Airbnb, Booking et autres + calendrier du site + réservations en cours). Sert de première étape de la réservation.
   Avail.view(host,B,done) dessine dans host ; done() passe à l'étape suivante avec B.a et B.b remplis. */
(function(){
const L=(window.I18N&&I18N.L)||'fr';
const TAG={fr:'fr-FR',en:'en-GB',es:'es-ES',ar:'ar-MA-u-nu-latn'}[L]||'fr-FR';
const pad=n=>String(n).padStart(2,'0');
const iso=d=>d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate());
const parse=s=>{const [y,m,d]=s.split('-').map(Number);return new Date(y,m-1,d,12)};
const add=(s,n)=>{const d=parse(s);d.setDate(d.getDate()+n);return iso(d)};
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const fMonth=new Intl.DateTimeFormat(TAG,{month:'long',year:'numeric'}),fLong=new Intl.DateTimeFormat(TAG,{weekday:'long',day:'numeric',month:'long',year:'numeric'}),fShort=new Intl.DateTimeFormat(TAG,{day:'numeric',month:'short'});
const wd=[...Array(7)].map((_,i)=>new Intl.DateTimeFormat(TAG,{weekday:L==='ar'?'narrow':'short'}).format(new Date(2024,0,1+i,12)).replace(/\.$/,'').slice(0,3));
const MONTHS=12,CACHE={};
const W={fr:['libre','occupé'],en:['free','unavailable'],es:['libre','ocupado'],ar:['متاح','محجوز']}[L]||['libre','occupé'];
function load(acc,unit,fallback){
  const k=acc+'--'+unit,api=window.SV_API||'';
  const now=Date.now();
  return fetch(api+'/api/avail?acc='+encodeURIComponent(acc)+'&unit='+encodeURIComponent(unit),{credentials:'omit',cache:'no-store'})
    .then(r=>r.ok?r.json():Promise.reject()).then(d=>{if(!d||!Array.isArray(d.blocks))throw 0;d.live=true;d.t=now;CACHE[k]=d;return d})
    .catch(()=>CACHE[k]||{blocks:fallback(),live:false,age:null,linked:[]});
}
function view(host,B,done){
  const it=B.item,today=iso(new Date());
  let busy=[],info=null,a=B.a0||'',b=B.b0||'',phase=a?'b':'a',seq=0;
  const nightBusy=d=>busy.some(k=>k.a<=d&&d<k.b);
  const limit=()=>{if(!a)return '';for(let i=0,d=a;i<400;i++,d=add(d,1))if(nightBusy(d)&&d>a)return d;return ''};
  const pxd=()=>(SV.px||{})[it.id+'--'+B.unit.id]||{};
  const night=d=>window.PX&&B.unit.p?PX.night(pxd(),B.unit.p,d).p:0;
  const price=()=>window.PX&&B.unit.p?PX.stay((SV.px||{})[it.id+'--'+B.unit.id]||{},B.unit.p,a,b):null;
  function draw(){
    const lim=limit();
    const ok=d=>d>=today&&(phase==='b'&&a&&d>a?(!lim||d<=lim):!nightBusy(d));
    let months='';const t0=new Date();let y=t0.getFullYear(),m=t0.getMonth();
    for(let i=0;i<MONTHS;i++){
      const first=new Date(y,m,1,12),lead=(first.getDay()+6)%7,n=new Date(y,m+1,0).getDate();
      let g='';for(let q=0;q<lead;q++)g+='<span></span>';
      for(let d=1;d<=n;d++){
        const s=y+'-'+pad(m+1)+'-'+pad(d),oc=nightBusy(s),can=ok(s);let c='cal-d av';
        if(oc)c+=' busy';else if(s>=today)c+=' free';
        if(!can)c+=' off';if(s===today)c+=' now';
        if(a&&s===a)c+=' sel a'+(b?' has':'');if(b&&s===b)c+=' sel b';if(a&&b&&s>a&&s<b)c+=' mid';
        const np=!oc&&s>=today?night(s):0,deal=np&&np<B.unit.p;if(deal)c+=' deal';
        g+='<button type="button" class="'+c+'" data-d="'+s+'" '+(can?'':'aria-disabled="true" ')+'aria-label="'+esc(fLong.format(parse(s))+(oc?', '+W[1]:s>=today?', '+W[0]+(np?', '+np+' MAD'+(deal?', Sabor Special Offers':''):''):''))+'">'+d+(np?'<small>'+Math.round(np)+'</small>':'')+'</button>';
      }
      months+='<section class="cal-m"><h3>'+esc(fMonth.format(first))+'</h3><div class="cal-g">'+g+'</div></section>';
      if(++m>11){m=0;y++}
    }
    const n=a&&b?Math.round((parse(b)-parse(a))/864e5):0,st=a&&b?price():null;
    const sum=!a?'<span>Choisissez votre arrivée</span>':!b?'<span>Choisissez votre départ</span>':'<span>'+esc(fShort.format(parse(a)))+' → '+esc(fShort.format(parse(b)))+'</span> · <span>'+n+'</span> <span>'+(n>1?'nuits':'nuit')+'</span>'+(st?' · <b>'+K.payAmt(st.total)+'</b>':'');
    const src=info&&info.linked&&info.linked.length;
    let sync='';
    if(info&&info.live){const mn=info.age==null?null:Math.max(1,Math.round(info.age/60));
      sync='<p class="av-sync"><i aria-hidden="true"></i><span>'+(src?'Synchronisé avec Airbnb et Booking':'Calendrier à jour')+'</span>'+(mn!=null&&mn<600?' · <span>mis à jour il y a</span> <span>'+mn+'</span> <span>minutes</span>':'')+'</p>'}
    else if(info)sync='<p class="av-sync off"><span>Calendrier indisponible, réessayez dans un instant.</span></p>';
    host.innerHTML='<p class="k-kick">Disponibilité</p><h2 id="k-bk-h">'+esc(it.name)+'</h2>'+
     (it.units.length>1?'<label class="k-f" for="av-u"><span>Appartement</span><select id="av-u">'+it.units.map((u,i)=>'<option value="'+i+'"'+(u===B.unit?' selected':'')+'>'+esc(u.n)+(u.p?' · '+K.money(u.p)+' / nuit':'')+'</option>').join('')+'</select></label>':'')+
     '<div class="av-leg"><span class="av-k free"></span><span>Libre</span><span class="av-k busy"></span><span>Occupé</span><span class="av-k deal"></span><span class="notranslate">Sabor Special Offers</span></div><p class="av-pn">Prix par nuit, en MAD</p>'+
     '<div class="av-wd" aria-hidden="true">'+wd.map(x=>'<span>'+esc(x)+'</span>').join('')+'</div>'+
     '<div class="av-sc'+(info?'':' wait')+'">'+months+'</div>'+sync+
     '<p class="av-sum" aria-live="polite">'+sum+'</p><button class="k-go" '+(a&&b?'':'disabled ')+'data-av-go>Continuer</button>';
    const sc=host.querySelector('.av-sc'),pos=draw.sc||0;sc.scrollTop=pos;sc.addEventListener('scroll',()=>{draw.sc=sc.scrollTop},{passive:true});
  }
  function fetchUnit(){
    const my=++seq;info=null;draw();
    load(it.id,B.unit.id,()=>((SV.cal||{})[it.id+'--'+B.unit.id]||{}).blocks||[]).then(d=>{if(my!==seq)return;info=d;busy=d.blocks;
      /* des dates déjà choisies qui viennent d'être prises : on repart de zéro */
      if(a&&b&&busy.some(k=>k.a<b&&a<k.b)){a='';b='';phase='a'}draw()});
  }
  host.onclick=e=>{
    const d=e.target.closest('.cal-d.av');
    if(d){const s=d.dataset.d;if(d.getAttribute('aria-disabled')==='true')return;
      if(phase==='b'&&a&&s>a){b=s;phase='a'}else{a=s;b='';phase='b'}draw();return}
    if(e.target.closest('[data-av-go]')&&a&&b){B.a=a;B.b=b;done()}
  };
  host.onchange=e=>{if(e.target.id==='av-u'){B.unit=B.item.units[+e.target.value];a='';b='';phase='a';draw.sc=0;fetchUnit()}};
  draw.sc=0;fetchUnit();
}
window.Avail={view};
})();
