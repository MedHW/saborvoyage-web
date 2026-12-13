/* Indicatif téléphonique : sélecteur avec drapeaux (img/flags, flag-icons MIT), recherche et ordre alphabétique.
   Phone.html({value:'+212',iso:'MA',name:'cc',id:''}) rend le bouton ; la valeur va dans un <input type=hidden data-c=cc>. */
(()=>{
const RAW='AF93 AL355 DZ213 AD376 AO244 AG1 AR54 AM374 AU61 AT43 AZ994 BS1 BH973 BD880 BB1 BY375 BE32 BZ501 BJ229 BT975 BO591 BA387 BW267 BR55 BN673 BG359 BF226 BI257 KH855 CM237 CA1 CV238 CF236 TD235 CL56 CN86 CO57 KM269 CG242 CD243 CR506 CI225 HR385 CU53 CY357 CZ420 DK45 DJ253 DM1 DO1 EC593 EG20 SV503 GQ240 ER291 EE372 SZ268 ET251 FJ679 FI358 FR33 GA241 GM220 GE995 DE49 GH233 GR30 GD1 GT502 GN224 GW245 GY592 HT509 HN504 HK852 HU36 IS354 IN91 ID62 IR98 IQ964 IE353 IL972 IT39 JM1 JP81 JO962 KZ7 KE254 KI686 KW965 KG996 LA856 LV371 LB961 LS266 LR231 LY218 LI423 LT370 LU352 MO853 MG261 MW265 MY60 MV960 ML223 MT356 MH692 MR222 MU230 MX52 FM691 MD373 MC377 MN976 ME382 MA212 MZ258 MM95 NA264 NR674 NP977 NL31 NZ64 NI505 NE227 NG234 KP850 MK389 NO47 OM968 PK92 PW680 PS970 PA507 PG675 PY595 PE51 PH63 PL48 PT351 PR1 QA974 RO40 RU7 RW250 KN1 LC1 VC1 WS685 SM378 ST239 SA966 SN221 RS381 SC248 SL232 SG65 SK421 SI386 SB677 SO252 ZA27 KR82 SS211 ES34 LK94 SD249 SR597 SE46 CH41 SY963 TW886 TJ992 TZ255 TH66 TL670 TG228 TO676 TT1 TN216 TR90 TM993 TV688 UG256 UA380 AE971 GB44 US1 UY598 UZ998 VU678 VA39 VE58 VN84 YE967 ZM260 ZW263 GP590 MQ596 RE262 GF594 NC687 PF689 YT262 GI350';
const PREF={'+1':'US','+7':'RU','+39':'IT','+262':'RE','+212':'MA','+44':'GB'};
const lang=(document.documentElement.lang||'fr').slice(0,2);
let DN=null;try{DN=new Intl.DisplayNames([lang],{type:'region'})}catch(e){}
const norm=s=>String(s).normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase();
const ALL=RAW.split(' ').map(s=>{const c=s.slice(0,2),n=(DN&&DN.of(c))||c;return {c,d:'+'+s.slice(2),n,k:norm(n)}}).sort((a,b)=>a.n.localeCompare(b.n,lang));
const PIN=['MA'];
const byIso=c=>ALL.find(x=>x.c===c);
const pick=(d,iso)=>byIso(iso)&&byIso(iso).d===d?byIso(iso):byIso(PREF[d])||ALL.find(x=>x.d===d)||byIso('MA');
const flag=c=>(window.SV_IMG||'')+'img/flags/'+c.toLowerCase()+'.svg';
const esc=s=>String(s).replace(/[&<>"]/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[m]));
const chev='<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
function html(o){o=o||{};const x=pick(o.value||'+212',o.iso);
  return '<div class="pp" data-pp><input type="hidden" data-c="'+esc(o.name||'cc')+'" data-iso="'+x.c+'" value="'+x.d+'"'+(o.id?' id="'+esc(o.id)+'"':'')+'>'+
   '<button type="button" class="pp-b" aria-haspopup="listbox" aria-expanded="false" aria-label="Indicatif du pays : '+esc(x.n)+' '+x.d+'"><img src="'+flag(x.c)+'" alt="" width="24" height="18"><span>'+x.d+'</span>'+chev+'</button></div>';}
function row(x,cur){return '<li role="option" id="pp-'+x.c+'" data-iso="'+x.c+'" aria-selected="'+(x.c===cur)+'"><img src="'+flag(x.c)+'" alt="" width="24" height="18" loading="lazy"><span class="pp-n">'+esc(x.n)+'</span><span class="pp-d">'+x.d+'</span></li>'}
function list(q,cur){const n=norm(q.trim()),dg=q.replace(/\D/g,'');
  const f=n?ALL.filter(x=>x.k.includes(n)||(dg&&x.d.slice(1).startsWith(dg))):ALL;
  if(!f.length)return '<li class="pp-e">Aucun pays trouvé</li>';
  return n?f.map(x=>row(x,cur)).join(''):'<li class="pp-h">Suggestion</li>'+PIN.map(c=>row(byIso(c),cur)).join('')+'<li class="pp-h">Tous les pays</li>'+f.map(x=>row(x,cur)).join('')}
let open=null;
function close(focus){if(!open)return;const {w,p}=open;p.remove();w.querySelector('.pp-b').setAttribute('aria-expanded','false');document.documentElement.classList.remove('pp-lock');if(focus)w.querySelector('.pp-b').focus();open=null}
function show(w){close();const h=w.querySelector('input[type=hidden]'),cur=h.dataset.iso;
  const p=document.createElement('div');p.className='pp-p';p.innerHTML='<div class="pp-top"><b>Indicatif du pays</b><button type="button" class="pp-x" aria-label="Fermer">×</button></div><input class="pp-s" type="search" placeholder="Rechercher un pays ou un indicatif" aria-label="Rechercher un pays" autocomplete="off"><ul class="pp-l" role="listbox" aria-label="Pays">'+list('',cur)+'</ul>';
  w.appendChild(p);open={w,p};w.querySelector('.pp-b').setAttribute('aria-expanded','true');
  if(matchMedia('(max-width:600px)').matches)document.documentElement.classList.add('pp-lock');
  const s=p.querySelector('.pp-s');s.focus({preventScroll:true});
  const sel=p.querySelector('[aria-selected=true]');if(sel){sel.classList.add('on');sel.scrollIntoView({block:'center'})}}
function choose(iso){if(!open)return;const x=byIso(iso),w=open.w,h=w.querySelector('input[type=hidden]');
  h.value=x.d;h.dataset.iso=x.c;const b=w.querySelector('.pp-b');b.querySelector('img').src=flag(x.c);b.querySelector('span').textContent=x.d;b.setAttribute('aria-label','Indicatif du pays : '+x.n+' '+x.d);
  close(true);h.dispatchEvent(new Event('input',{bubbles:true}));h.dispatchEvent(new Event('change',{bubbles:true}))}
document.addEventListener('click',e=>{
  const b=e.target.closest('.pp-b');if(b){const w=b.closest('[data-pp]');if(open&&open.w===w)close(true);else show(w);return}
  if(e.target.closest('.pp-x')){close(true);return}
  const li=e.target.closest('.pp-l li[data-iso]');if(li){choose(li.dataset.iso);return}
  if(open&&!e.target.closest('.pp-p'))close()});
document.addEventListener('input',e=>{if(!e.target.classList.contains('pp-s')||!open)return;const ul=open.p.querySelector('.pp-l');ul.innerHTML=list(e.target.value,open.w.querySelector('input[type=hidden]').dataset.iso);const f=ul.querySelector('li[data-iso]');if(f)f.classList.add('on')});
document.addEventListener('keydown',e=>{if(!open||!open.p.contains(e.target))return;
  const items=[...open.p.querySelectorAll('.pp-l li[data-iso]')],i=items.findIndex(x=>x.classList.contains('on'));
  if(e.key==='Escape'){e.preventDefault();e.stopPropagation();close(true)}
  else if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();const j=Math.max(0,Math.min(items.length-1,i+(e.key==='ArrowDown'?1:-1)));items.forEach(x=>x.classList.remove('on'));if(items[j]){items[j].classList.add('on');items[j].scrollIntoView({block:'nearest'});open.p.querySelector('.pp-s').setAttribute('aria-activedescendant',items[j].id)}}
  else if(e.key==='Enter'){e.preventDefault();if(items[i<0?0:i])choose(items[i<0?0:i].dataset.iso)}
  else if(e.key==='Tab')close()});

/* Nombre de chiffres du numéro national (sans l'indicatif ni le 0 initial), par pays. Autres pays : 6 à 12. */
const LEN=(()=>{const o={},t='MA9 FR9 ES9 PT9 NL9 CH9 PL9 CZ9 SK9 RO9 SA9 UA9 CL9 AU9 ZA9 SN9 TN8 QA8 KW8 BH8 OM8 NO8 DK8 SG8 HK8 SI8 LV8 LT8 ML8 MR8 US10 CA10 IN10 TR10 RU10 KZ10 MX10 AR10 CO10 PH10 PK10 BD10 GR10 CI10 GB9-10 DE7-11 IT6-11 BE8-9 AT7-12 IE7-9 LU6-11 DZ8-9 EG9-10 AE8-9 JO8-9 LB7-8 CN10-11 JP9-10 KR9-10 NZ8-10 BR10-11 PE8-9 SE7-10 FI6-11 HU8-9 BG8-9 HR8-9 RS8-9 IL8-9 MC8-9 EE7-8 IS7 NG8-10 ID9-12 MY9-10 TH8-9 VN9-10';
  t.split(' ').forEach(x=>{const m=/^([A-Z]{2})(\d+)(?:-(\d+))?$/.exec(x);o[m[1]]=[+m[2],+(m[3]||m[2])]});
  ALL.forEach(x=>{if(!o[x.c]&&x.d==='+1')o[x.c]=[10,10]});return o})();
const KEEP0={IT:1,SM:1,VA:1};/* pays où le 0 fait partie du numéro */
function digits(iso,num,cc){let d=String(num||'').replace(/[^\d+]/g,'');const c=String(cc||'').replace(/\D/g,'');
  if(d.startsWith('+'))d=d.slice(1),d=c&&d.startsWith(c)?d.slice(c.length):d;
  else if(d.startsWith('00')&&c&&d.slice(2).startsWith(c))d=d.slice(2+c.length);
  d=d.replace(/\D/g,'');if(!KEEP0[iso]&&d.startsWith('0'))d=d.slice(1);return d}
/* message pour le formulaire, ou '' si le numéro va */
function problem(iso,num,cc){const r=check(iso,num,cc);if(r.ok)return '';if(r.st==='empty')return 'Indiquez un numéro de téléphone.';return 'Numéro de téléphone incomplet : '+(r.min===r.max?r.min:r.min+' à '+r.max)+' chiffres attendus.'}
function check(iso,num,cc){const [mn,mx]=LEN[iso]||[6,12],n=digits(iso,num,cc).length;return {ok:n>=mn&&n<=mx,n,min:mn,max:mx,st:n===0?'empty':n<mn?'short':n>mx?'long':'ok'}}
const T=s=>window.I18N?I18N.t(s):s;
function hint(inp){const w=inp.closest('.ttel');if(!w)return;const h=w.querySelector('input[type=hidden][data-iso]');if(!h)return;
  const iso=h.dataset.iso,x=byIso(iso)||{n:iso},r=check(iso,inp.value,h.value);
  /* pas plus de chiffres que le pays n'en a : on coupe ce qui dépasse */
  if(r.st==='long'){let extra=r.n-r.max,v=inp.value;while(extra>0&&v){const i=v.search(/\d(?=\D*$)/);if(i<0)break;v=v.slice(0,i)+v.slice(i+1);extra--}inp.value=v.replace(/\s+$/,'');inp.dispatchEvent(new Event('input',{bubbles:true}));return}
  let el=w.parentNode.querySelector('.ph-hint');if(!el){el=document.createElement('small');el.className='ph-hint';el.setAttribute('aria-live','polite');w.insertAdjacentElement('afterend',el)}
  const want=r.min===r.max?String(r.min):r.min+' à '+r.max;
  el.className='ph-hint'+(r.st==='ok'?' ok':r.st==='short'&&inp.dataset.touched?' bad':'');
  el.textContent=r.st==='ok'?T('Numéro valide')+' ✓':T(want+' chiffres pour ce pays')+' ('+x.n+')'+(KEEP0[iso]?'':', '+T('sans le 0 du début'));
  inp.setAttribute('aria-invalid',String(r.st==='short'&&!!inp.dataset.touched))}
document.addEventListener('input',e=>{const t=e.target;
  if(t.type==='tel'&&t.closest('.ttel'))hint(t);
  else if(t.type==='hidden'&&t.dataset.iso!=null){const w=t.closest('.ttel');const i=w&&w.querySelector('input[type=tel]');if(i)hint(i)}});
document.addEventListener('focusout',e=>{const t=e.target;if(t.type==='tel'&&t.closest('.ttel')){t.dataset.touched='1';hint(t)}});
window.Phone={html,list:ALL,pick,check,hint,problem};
})();
