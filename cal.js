/* Calendrier et heure maison (remplace les champs date/heure du navigateur, qui ne s'ouvrent pas
   partout). Ordinateur : fenêtre sous le champ. Mobile : feuille plein écran. Aucune dépendance.
   Cal.date(attrs,value,{min,label}) / Cal.time(attrs,value,{label}) : HTML d'un champ (bouton + valeur cachée).
   Cal.range({a,b,min,blocked,anchor,focus,onDone}) : arrivée / départ (logements). */
(function(){
const L=(window.I18N&&I18N.L)||'fr';
const TAG={fr:'fr-FR',en:'en-GB',es:'es-ES',ar:'ar-MA-u-nu-latn',de:'de-DE',ru:'ru-RU',zh:'zh-CN',ja:'ja-JP',ko:'ko-KR'}[L]||'fr-FR';
const S={
 fr:{pick:'Choisir',arr:'Arrivée',dep:'Départ',date:'Date',time:'Heure',ok:'Valider',x:'Fermer',prev:'Mois précédent',next:'Mois suivant',n1:'nuit',nn:'nuits',selA:'Choisissez l\'arrivée',selB:'Choisissez le départ',busy:'Complet',hh:'Heure',mm:'Minutes',free:'Les dates barrées sont déjà réservées.'},
 en:{pick:'Choose',arr:'Check-in',dep:'Check-out',date:'Date',time:'Time',ok:'Confirm',x:'Close',prev:'Previous month',next:'Next month',n1:'night',nn:'nights',selA:'Choose check-in',selB:'Choose check-out',busy:'Unavailable',hh:'Hour',mm:'Minutes',free:'Crossed-out dates are already booked.'},
 es:{pick:'Elegir',arr:'Llegada',dep:'Salida',date:'Fecha',time:'Hora',ok:'Confirmar',x:'Cerrar',prev:'Mes anterior',next:'Mes siguiente',n1:'noche',nn:'noches',selA:'Elija la llegada',selB:'Elija la salida',busy:'No disponible',hh:'Hora',mm:'Minutos',free:'Las fechas tachadas ya están reservadas.'},
 de:{pick:'Wählen',arr:'Anreise',dep:'Abreise',date:'Datum',time:'Uhrzeit',ok:'Bestätigen',x:'Schließen',prev:'Vorheriger Monat',next:'Nächster Monat',n1:'Nacht',nn:'Nächte',selA:'Anreise wählen',selB:'Abreise wählen',busy:'Nicht verfügbar',hh:'Stunde',mm:'Minuten',free:'Durchgestrichene Tage sind bereits gebucht.'},
 ru:{pick:'Выбрать',arr:'Заезд',dep:'Выезд',date:'Дата',time:'Время',ok:'Подтвердить',x:'Закрыть',prev:'Предыдущий месяц',next:'Следующий месяц',n1:'ночь',nn:'ночей',selA:'Выберите дату заезда',selB:'Выберите дату выезда',busy:'Занято',hh:'Часы',mm:'Минуты',free:'Зачёркнутые даты уже забронированы.'},
 zh:{pick:'选择',arr:'入住',dep:'退房',date:'日期',time:'时间',ok:'确认',x:'关闭',prev:'上个月',next:'下个月',n1:'晚',nn:'晚',selA:'请选择入住日期',selB:'请选择退房日期',busy:'不可订',hh:'时',mm:'分',free:'划线的日期已被预订。'},
 ja:{pick:'選択',arr:'到着',dep:'出発',date:'日付',time:'時間',ok:'確定',x:'閉じる',prev:'前の月',next:'次の月',n1:'泊',nn:'泊',selA:'到着日をお選びください',selB:'出発日をお選びください',busy:'満室',hh:'時',mm:'分',free:'線の入った日はすでに予約済みです。'},
 ko:{pick:'선택',arr:'도착',dep:'출발',date:'날짜',time:'시간',ok:'확인',x:'닫기',prev:'이전 달',next:'다음 달',n1:'박',nn:'박',selA:'도착일을 선택하세요',selB:'출발일을 선택하세요',busy:'예약 불가',hh:'시',mm:'분',free:'줄이 그어진 날짜는 이미 예약되었습니다.'},
 ar:{pick:'اختر',arr:'الوصول',dep:'المغادرة',date:'التاريخ',time:'الوقت',ok:'تأكيد',x:'إغلاق',prev:'الشهر السابق',next:'الشهر التالي',n1:'ليلة',nn:'ليالٍ',selA:'اختر تاريخ الوصول',selB:'اختر تاريخ المغادرة',busy:'غير متاح',hh:'الساعة',mm:'الدقائق',free:'التواريخ المشطوبة محجوزة.'}
}[L]||{};
const T=(k)=>S[k]||'';
const pad=n=>String(n).padStart(2,'0');
const iso=d=>d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate());
const parse=s=>{const [y,m,d]=s.split('-').map(Number);return new Date(y,m-1,d,12)};
const add=(s,n)=>{const d=parse(s);d.setDate(d.getDate()+n);return iso(d)};
const todayIso=()=>iso(new Date());
const F=(o)=>new Intl.DateTimeFormat(TAG,o);
const fMonth=F({month:'long',year:'numeric'}),fLong=F({weekday:'long',day:'numeric',month:'long',year:'numeric'});
const fShort=F({weekday:'short',day:'numeric',month:'short'}),fShortY=F({weekday:'short',day:'numeric',month:'short',year:'numeric'});
const wd=[...Array(7)].map((_,i)=>{const s=F({weekday:L==='ar'?'narrow':'short'}).format(new Date(2024,0,1+i,12));return s.replace(/\.$/,'').slice(0,L==='ar'?3:3)});
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function fmt(s){if(!s)return '';const d=parse(s);return (d.getFullYear()===new Date().getFullYear()?fShort:fShortY).format(d)}
const ICO={
 cal:'<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.500" y="5" width="17" height="15.500" rx="2"/><path d="M3.500 10h17M8 3v4M16 3v4"/></svg>',
 clk:'<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.500"/><path d="M12 7.500V12l3 2"/></svg>',
 l:'<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>',
 r:'<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>'
};

/* ---- champs (HTML) ---- */
function btn(kind,own,text,extra){return '<button type="button" class="cal-b'+(text?'':' emp')+'" data-cal="'+kind+'"'+(extra||'')+' aria-haspopup="dialog">'+(kind==='time'?ICO.clk:ICO.cal)+'<span class="cal-v">'+esc(text||T('pick'))+'</span></button>'}
function date(attrs,value,o){o=o||{};return '<span class="cal-w">'+btn('date',0,fmt(value),' data-min="'+esc(o.min||'')+'"'+(o.src?' data-src="'+esc(o.src)+'"':'')+' data-label="'+esc(o.label||'')+'" aria-label="'+esc((o.label||T('date'))+(value?' : '+fLong.format(parse(value)):''))+'"')+'<input type="hidden" '+attrs+' value="'+esc(value||'')+'"></span>'}
function time(attrs,value,o){o=o||{};return '<span class="cal-w">'+btn('time',0,value,' data-label="'+esc(o.label||'')+'" aria-label="'+esc((o.label||T('time'))+(value?' : '+value:''))+'"')+'<input type="hidden" '+attrs+' value="'+esc(value||'')+'"></span>'}

/* ---- fenêtre ---- */
let cur=null;
const mobile=()=>matchMedia('(max-width:720px)').matches;
function close(restore){
  if(!cur)return;const c=cur;cur=null;
  document.removeEventListener('keydown',c.key,true);removeEventListener('resize',c.rs);
  c.root.remove();document.documentElement.classList.remove('cal-open');
  if(restore!==false&&c.back)setTimeout(()=>{const a=c.back();a&&a.isConnected&&a.focus({preventScroll:true})},0);
}
function shell(o){
  close(false);
  const root=document.createElement('div');root.className='cal-root'+(o.mob?' mob':'');
  root.innerHTML='<div class="cal-bg"></div><div class="cal-box" role="dialog" aria-modal="true" aria-label="'+esc(o.title)+'" tabindex="-1"><div class="cal-top"><b>'+esc(o.title)+'</b><button type="button" class="cal-x" aria-label="'+esc(T('x'))+'">'+'<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div><div class="cal-in"></div><div class="cal-ft"></div></div>';
  document.body.appendChild(root);
  const box=root.querySelector('.cal-box');
  if(o.mob)document.documentElement.classList.add('cal-open');
  root.querySelector('.cal-bg').addEventListener('click',()=>close());
  root.querySelector('.cal-x').addEventListener('click',()=>close());
  const key=e=>{
    if(e.key==='Escape'){e.preventDefault();e.stopPropagation();close();return}
    if(e.key==='Tab'){const f=[...box.querySelectorAll('button:not([disabled]),[tabindex="0"]')].filter(x=>x.offsetParent);if(!f.length)return;
      const a=f[0],z=f[f.length-1];if(e.shiftKey&&(document.activeElement===a||document.activeElement===box)){e.preventDefault();z.focus()}else if(!e.shiftKey&&document.activeElement===z){e.preventDefault();a.focus()}}
  };
  document.addEventListener('keydown',key,true);
  cur={root,box,key,back:o.back,rs:null};
  /* ordinateur : on pose la fenêtre sous le champ, ou au-dessus s'il n'y a pas la place */
  const place=()=>{
    if(o.mob||o.sheet||!o.anchor||!o.anchor.isConnected)return;
    const r=o.anchor.getBoundingClientRect(),vw=innerWidth,vh=innerHeight,w=box.offsetWidth,h=box.offsetHeight;
    let x=L==='ar'?r.right-w:r.left;x=Math.max(8,Math.min(x,vw-w-8));
    let y=r.bottom+8;if(y+h>vh-8){const up=r.top-8-h;y=up>=8?up:Math.max(8,vh-h-8)}
    box.style.left=x+'px';box.style.top=y+'px';
  };
  const m0=mobile();cur.place=place;cur.rs=()=>{if(mobile()!==m0)close();else place()};addEventListener('resize',cur.rs);
  return {root,box,inn:root.querySelector('.cal-in'),ft:root.querySelector('.cal-ft')};
}

/* ---- calendrier ---- */
function monthHTML(y,m,row){
  const first=new Date(y,m,1,12),lead=(first.getDay()+6)%7,n=new Date(y,m+1,0).getDate();
  let h='<section class="cal-m" data-m="'+y+'-'+pad(m+1)+'"><h3>'+esc(fMonth.format(first))+'</h3>'+(row?'<div class="cal-wd" aria-hidden="true">'+wd.map(x=>'<span>'+esc(x)+'</span>').join('')+'</div>':'')+'<div class="cal-g">';
  for(let i=0;i<lead;i++)h+='<span></span>';
  for(let d=1;d<=n;d++){const s=y+'-'+pad(m+1)+'-'+pad(d);h+='<button type="button" class="cal-d" data-d="'+s+'" tabindex="-1">'+d+'</button>'}
  return h+'</div></section>';
}
function openCal(o){
  /* o: mode 'one'|'range', a, b, min, max, blocked(nuit)->bool, title, anchor, onDone(a,b), focus 'a'|'b' */
  const mob=mobile(),today=todayIso(),min=o.min&&o.min>today?o.min:today,range=o.mode==='range';
  const sh=shell({title:o.title||(range?T('arr')+' → '+T('dep'):T('date')),anchor:o.anchor,mob,back:o.back});
  let sA=o.a||'',sB=range?(o.b||''):'',phase=range&&(o.focus==='b'&&sA)?'b':'a',hov='',view=(sA||min).slice(0,7);
  if(sA&&sA<min)sA='';
  const blocked=o.blocked||(()=>false);
  const nightLimit=()=>{/* première nuit prise après l'arrivée : on peut partir ce jour-là, pas plus loin */
    if(!sA)return '';for(let i=0,d=sA;i<400;i++,d=add(d,1)){if(blocked(d))return d}return ''};
  let lim='';
  const okDay=d=>{
    if(d<min||(o.max&&d>o.max))return false;
    if(!range)return !blocked(d);
    if(phase==='b'&&sA&&d>sA)return !lim||d<=lim;
    return !blocked(d);
  };
  const inn=sh.inn,ft=sh.ft;
  const months=n=>{let [y,m]=view.split('-').map(Number);m--;let h='';for(let i=0;i<n;i++){h+=monthHTML(y,m,true);m++;if(m>11){m=0;y++}}return h};
  const head='<div class="cal-wd" aria-hidden="true">'+wd.map(x=>'<span>'+esc(x)+'</span>').join('')+'</div>';
  if(mob){
    const [y0,m0]=min.split('-').map(Number);let h='',y=y0,m=m0-1;
    for(let i=0;i<15;i++){h+=monthHTML(y,m);m++;if(m>11){m=0;y++}}
    inn.innerHTML=head+'<div class="cal-sc">'+h+'</div>';
  }else{
    inn.innerHTML='<div class="cal-nav"><button type="button" class="cal-pn" data-nav="-1" aria-label="'+esc(T('prev'))+'">'+ICO.l+'</button><button type="button" class="cal-pn" data-nav="1" aria-label="'+esc(T('next'))+'">'+ICO.r+'</button></div><div class="cal-ms'+(range?' two':'')+'"></div>';
    drawDesk();
  }
  function drawDesk(){
    const box=inn.querySelector('.cal-ms'),n=range?2:1;box.innerHTML=months(n);
    const mnY=min.slice(0,7);
    inn.querySelector('[data-nav="-1"]').disabled=view<=mnY;
    paint();sh.box.style.visibility='';cur&&cur.place&&cur.place();
  }
  function paint(){
    lim=range&&sA?nightLimit():'';
    const hi=range&&phase==='b'&&sA?(sB&&!hov?sB:hov):'';
    inn.querySelectorAll('.cal-d').forEach(b=>{
      const d=b.dataset.d,ok=okDay(d),occ=blocked(d);let c='cal-d';
      if(!ok)c+=' off';if(occ)c+=' busy';if(d===today)c+=' now';
      if(range){
        const e=sB||(phase==='b'?hov:'');
        if(d===sA)c+=' sel a'+(e&&e>sA?' has':'');
        if(e&&e>sA&&d===e)c+=' sel b';
        if(sA&&e&&d>sA&&d<e)c+=' mid';
      }else if(d===sA)c+=' sel';
      if(o.price&&!range){const pr=ok&&!occ?o.price(d):'';const k=pr?pr:'';if(b.dataset.p!==String(k)){b.dataset.p=k;b.innerHTML=(+d.slice(8))+(k?'<i class="cal-p">'+esc(k)+'</i>':'')}}
      if(o.mark&&ok&&!occ)c+=o.mark(d);
      b.className=c;b.setAttribute('aria-disabled',ok?'false':'true');
      b.setAttribute('aria-pressed',(d===sA||(range&&d===sB))?'true':'false');
      b.setAttribute('aria-label',fLong.format(parse(d))+(occ?', '+T('busy'):'')+(o.keys&&ok&&!occ?o.keys.filter(k=>(' '+c+' ').includes(' '+k[0]+' ')).map(k=>', '+(window.I18N&&I18N.t?I18N.t(k[1]):k[1])).join(''):''));
    });
    foot();
  }
  function foot(){
    if(!range){ft.innerHTML=(o.keys&&o.keys.length?'<p class="cal-keys">'+o.keys.map(k=>'<span class="ck-'+k[0]+'">'+esc(k[1])+'</span>').join('')+'</p>':'')+(o.note?'<p class="cal-hint">'+esc(o.note)+'</p>':blocked&&o.blocked?'<p class="cal-hint">'+esc(T('free'))+'</p>':'');return}
    const n=sA&&sB?Math.round((parse(sB)-parse(sA))/864e5):0;
    const msg=!sA?T('selA'):!sB?T('selB'):fmt(sA)+' → '+fmt(sB)+' · '+n+' '+(n>1?T('nn'):T('n1'));
    ft.innerHTML='<p class="cal-sum">'+esc(msg)+'</p>'+(o.blocked?'<p class="cal-hint">'+esc(T('free'))+'</p>':'')+(mob?'<button type="button" class="cal-ok" '+(sA&&sB?'':'disabled')+'>'+esc(T('ok'))+'</button>':'');
    const ok=ft.querySelector('.cal-ok');ok&&ok.addEventListener('click',finish);
  }
  function finish(){const a=sA,b=sB;close();o.onDone&&o.onDone(a,b)}
  function pick(d){
    if(!okDay(d))return;
    if(!range){sA=d;close();o.onDone&&o.onDone(d);return}
    if(phase==='b'&&sA&&d>sA){sB=d;paint();if(!mob)finish();return}
    sA=d;sB='';phase='b';hov='';paint();
  }
  inn.addEventListener('click',e=>{
    const n=e.target.closest('[data-nav]');
    if(n){const [y,m]=view.split('-').map(Number),x=new Date(y,m-1+ +n.dataset.nav,1,12);view=iso(x).slice(0,7);drawDesk();return}
    const b=e.target.closest('.cal-d');if(b)pick(b.dataset.d);
  });
  if(range&&!mob)inn.addEventListener('pointerover',e=>{if(e.pointerType==='touch')return;const b=e.target.closest('.cal-d');const d=b&&phase==='b'?b.dataset.d:'';if(d!==hov){hov=d;if(!sB)paint()}});
  /* clavier : flèches, début/fin de semaine, pages = mois */
  inn.addEventListener('keydown',e=>{
    const b=e.target.closest('.cal-d');if(!b)return;
    const step={ArrowLeft:L==='ar'?1:-1,ArrowRight:L==='ar'?-1:1,ArrowUp:-7,ArrowDown:7,Home:-((parse(b.dataset.d).getDay()+6)%7),End:6-((parse(b.dataset.d).getDay()+6)%7)}[e.key];
    let t='';
    if(step!=null)t=add(b.dataset.d,step);
    else if(e.key==='PageDown'||e.key==='PageUp'){const x=parse(b.dataset.d);x.setMonth(x.getMonth()+(e.key==='PageDown'?1:-1));t=iso(x)}
    else if(e.key==='Enter'||e.key===' '){e.preventDefault();pick(b.dataset.d);return}
    else return;
    e.preventDefault();if(t<min)return;goto(t);
  });
  function goto(t){
    let el=inn.querySelector('[data-d="'+t+'"]');
    if(!el&&!mob){view=t.slice(0,7);drawDesk();el=inn.querySelector('[data-d="'+t+'"]')}
    if(el){inn.querySelectorAll('.cal-d[tabindex="0"]').forEach(x=>x.tabIndex=-1);el.tabIndex=0;el.focus({preventScroll:!mob?false:false})}
  }
  paint();
  const start=sA&&inn.querySelector('[data-d="'+sA+'"]')?sA:min;
  if(!mob)sh.box.style.visibility='hidden';
  requestAnimationFrame(()=>{
    if(!mob){cur&&cur.place&&cur.place();sh.box.style.visibility=''}
    const el=inn.querySelector('[data-d="'+start+'"]');
    if(el){el.tabIndex=0;if(mob){const sc=inn.querySelector('.cal-sc'),mo=el.closest('.cal-m');sc.scrollTop=mo.offsetTop-sc.offsetTop-4}el.focus({preventScroll:true})}else sh.box.focus({preventScroll:true});
  });
}

/* ---- heure ---- */
function openTime(o){
  const mob=mobile(),sh=shell({title:o.title,anchor:o.anchor,mob:false,back:o.back,sheet:mob});
  if(mob)sh.root.classList.add('sheet');
  let [h,m]=(o.value||'12:00').split(':').map(Number);if(isNaN(h)){h=12;m=0}
  m=Math.round(m/15)*15%60;
  const inn=sh.inn;
  inn.innerHTML='<div class="cal-hh" role="group" aria-label="'+esc(T('hh'))+'">'+[...Array(24)].map((_,i)=>'<button type="button" data-h="'+i+'">'+pad(i)+'</button>').join('')+'</div><p class="cal-l">'+esc(T('mm'))+'</p><div class="cal-mm" role="group" aria-label="'+esc(T('mm'))+'">'+[0,15,30,45].map(i=>'<button type="button" data-m="'+i+'">'+pad(i)+'</button>').join('')+'</div>';
  sh.ft.innerHTML='<p class="cal-sum"></p><button type="button" class="cal-ok">'+esc(T('ok'))+'</button>';
  const sum=sh.ft.querySelector('.cal-sum');
  const paint=()=>{inn.querySelectorAll('[data-h]').forEach(b=>{const on=+b.dataset.h===h;b.classList.toggle('on',on);b.setAttribute('aria-pressed',on)});inn.querySelectorAll('[data-m]').forEach(b=>{const on=+b.dataset.m===m;b.classList.toggle('on',on);b.setAttribute('aria-pressed',on)});sum.textContent=pad(h)+':'+pad(m)};
  inn.addEventListener('click',e=>{const a=e.target.closest('[data-h]'),b=e.target.closest('[data-m]');if(a)h=+a.dataset.h;if(b)m=+b.dataset.m;if(a||b)paint()});
  sh.ft.querySelector('.cal-ok').addEventListener('click',()=>{close();o.onDone(pad(h)+':'+pad(m))});
  paint();cur.place();
  requestAnimationFrame(()=>{cur&&cur.place();const el=inn.querySelector('[data-h="'+h+'"]');el&&el.focus({preventScroll:true})});
}

/* ---- branchement : un seul écouteur pour tous les champs de la page ---- */
function hiddenOf(b){return b.parentNode.querySelector('input[type=hidden]')}
function sel(inp){const a=[...inp.attributes].find(x=>/^(data-|id$)/.test(x.name));return a?'input[type=hidden]['+a.name+(a.name==='id'?'="'+a.value+'"':'="'+a.value+'"')+']':null}
document.addEventListener('click',e=>{
  const b=e.target.closest('.cal-b[data-cal]');if(!b)return;
  e.preventDefault();
  const inp=hiddenOf(b);if(!inp)return;
  const s=sel(inp),back=()=>(s&&document.querySelector(s)?document.querySelector(s).parentNode.querySelector('.cal-b'):b);
  const set=v=>{inp.value=v;const t=b.querySelector('.cal-v');
    inp.dispatchEvent(new Event('change',{bubbles:true}));
    /* le formulaire peut se redessiner : on cherche le champ à nouveau */
    const n=s&&document.querySelector(s);const nb=n&&n.parentNode.querySelector('.cal-b');
    const bb=nb||b;const tv=bb.querySelector('.cal-v');
    if(tv){tv.textContent=(b.dataset.cal==='time'?v:fmt(v))||T('pick');bb.classList.toggle('emp',!v)}
    bb.setAttribute('aria-label',(b.dataset.label||T(b.dataset.cal))+' : '+(b.dataset.cal==='time'?v:fLong.format(parse(v))));
  };
  if(b.dataset.cal==='time')openTime({anchor:b,title:b.dataset.label||T('time'),value:inp.value,back,onDone:set});
  else{const sc=b.dataset.src&&window.CalSrc?window.CalSrc(b.dataset.src):null;
    openCal({mode:'one',anchor:b,title:b.dataset.label||T('date'),a:inp.value,min:b.dataset.min||'',back,onDone:set,...(sc?{blocked:sc.closed,price:sc.price,note:sc.note,mark:sc.mark,keys:sc.keys}:{})})}
});
window.Cal={date,time,fmt,esc,range:o=>openCal(Object.assign({mode:'range'},o)),close,btnRange:(role,value,label)=>'<div class="k-f cal-k"><span>'+esc(label)+'</span>'+btn('range',0,fmt(value),' data-role="'+role+'" aria-label="'+esc(label+(value?' : '+fLong.format(parse(value)):''))+'"')+'</div>'};
})();
