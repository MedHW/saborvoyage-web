/* Monnaie d'affichage. La base de TOUT est le dirham (MAD) : prix, paiement Payzone et factures.
   Le client peut voir les prix convertis dans sa monnaie, à titre indicatif : taux du jour récupérés par /rates.php
   (cache serveur 30 min, cache navigateur 30 min). Sans taux fiable, on affiche les dirhams seuls, jamais un taux inventé. */
(function(){
const L=document.documentElement.lang||'fr';
const LOC={fr:'fr-FR',en:'en-GB',es:'es-ES',ar:'ar-MA-u-nu-latn',de:'de-DE',ru:'ru-RU',zh:'zh-CN',ja:'ja-JP',ko:'ko-KR'}[L]||'fr-FR';
const LIST=['MAD','EUR','USD','GBP','CAD','CHF','AUD','AED','SAR','QAR','KWD','SEK','NOK','DKK','JPY','CNY','TRY'];
const T={
  fr:{lab:'Monnaie',note:(r,d,x)=>'Prix en dirhams (MAD). Conversion indicative au taux du '+d+' ('+x+') : le paiement et la facture sont toujours en MAD.',only:'Prix en dirhams (MAD). Le paiement et la facture sont en MAD.'},
  en:{lab:'Currency',note:(r,d,x)=>'Prices are in Moroccan dirhams (MAD). Conversion is indicative, at the rate of '+d+' ('+x+'): payment and invoice are always in MAD.',only:'Prices are in Moroccan dirhams (MAD). Payment and invoice are in MAD.'},
  es:{lab:'Moneda',note:(r,d,x)=>'Precios en dírhams (MAD). Conversión orientativa al cambio del '+d+' ('+x+'): el pago y la factura son siempre en MAD.',only:'Precios en dírhams (MAD). El pago y la factura son en MAD.'},
  de:{lab:'Währung',note:(r,d,x)=>'Preise in marokkanischen Dirham (MAD). Unverbindliche Umrechnung zum Kurs vom '+d+' ('+x+'): Zahlung und Rechnung erfolgen immer in MAD.',only:'Preise in marokkanischen Dirham (MAD). Zahlung und Rechnung erfolgen in MAD.'},
  ru:{lab:'Валюта',note:(r,d,x)=>'Цены указаны в марокканских дирхамах (MAD). Пересчёт ориентировочный, по курсу на '+d+' ('+x+'): оплата и счёт всегда в MAD.',only:'Цены указаны в марокканских дирхамах (MAD). Оплата и счёт в MAD.'},
  zh:{lab:'货币',note:(r,d,x)=>'价格以摩洛哥迪拉姆（MAD）计。换算仅供参考，按 '+d+' 汇率（'+x+'）：支付与发票始终以 MAD 结算。',only:'价格以摩洛哥迪拉姆（MAD）计。支付与发票以 MAD 结算。'},
  ja:{lab:'通貨',note:(r,d,x)=>'料金はモロッコ・ディルハム（MAD）建てです。換算額は '+d+' のレート（'+x+'）による目安で、お支払いと請求書は常に MAD です。',only:'料金はモロッコ・ディルハム（MAD）建てです。お支払いと請求書は MAD です。'},
  ko:{lab:'통화',note:(r,d,x)=>'요금은 모로코 디르함(MAD) 기준입니다. 환산 금액은 '+d+' 환율('+x+')에 따른 참고용이며, 결제와 인보이스는 항상 MAD로 처리됩니다.',only:'요금은 모로코 디르함(MAD) 기준입니다. 결제와 인보이스는 MAD로 처리됩니다.'},
  ar:{lab:'العملة',note:(r,d,x)=>'الأسعار بالدرهم المغربي (MAD). التحويل تقريبي حسب سعر '+d+' ('+x+')، والدفع والفاتورة دائماً بالدرهم.',only:'الأسعار بالدرهم المغربي (MAD). الدفع والفاتورة بالدرهم.'}
}[L]||{};
let cur='MAD';try{const c=localStorage.getItem('sv-cur');if(LIST.includes(c))cur=c}catch(e){}
let R=null;// {rates,updated,src}
try{const c=JSON.parse(localStorage.getItem('sv-rates')||'null');if(c&&c.rates&&Date.now()-c.at<12*3600e3)R=c}catch(e){}
const nf={};
function fmt(v,c,d){const k=c+d;return (nf[k]=nf[k]||new Intl.NumberFormat(LOC,{style:'currency',currency:c,currencyDisplay:'narrowSymbol',maximumFractionDigits:d,minimumFractionDigits:0})).format(v)}
const MADSYM=L==='ar'?'د.م.':'MAD';
function mad(n){return (Math.round(n*100)/100).toLocaleString(LOC,{maximumFractionDigits:2})+' '+MADSYM}
function rate(c){return c==='MAD'?1:(R&&R.rates&&R.rates[c])||0}
function conv(n,c){const r=rate(c);if(!r)return null;const v=n*r;return fmt(v,c,c==='JPY'||Math.abs(v)>=10?0:2)}
function on(){return cur!=='MAD'&&rate(cur)>0}
/* prix affiché dans la monnaie choisie (≈ si converti) */
function show(n){return on()?'≈ '+conv(n,cur):mad(n)}
/* montant réellement débité : toujours en MAD, avec l'équivalent entre parenthèses si une autre monnaie est choisie */
function pay(n){return on()?mad(n)+' (≈ '+conv(n,cur)+')':mad(n)}
function note(){
  if(!on())return T.only||'';
  const r=rate(cur),x='1 '+(new Intl.NumberFormat(LOC,{style:'currency',currency:cur,currencyDisplay:'narrowSymbol',maximumFractionDigits:0}).format(1).replace(/[\d\s.,  ]/g,'')||cur)+' = '+(1/r).toLocaleString(LOC,{maximumFractionDigits:2})+' MAD';
  const d=R&&R.updated?new Date(R.updated+'T12:00:00Z').toLocaleDateString(LOC,{day:'numeric',month:'long'}):'';
  return T.note(r,d,x);
}
const C=window.CUR={LIST,get cur(){return cur},mad,show,pay,note,on,conv,rate,set(c){if(!LIST.includes(c))return;cur=c;try{localStorage.setItem('sv-cur',c)}catch(e){}sync();dispatchEvent(new CustomEvent('sv:cur'))}};
/* sélecteur : à côté du choix de langue */
let sel=null;
function name(c){try{return new Intl.DisplayNames([LOC],{type:'currency'}).of(c)||c}catch(e){return c}}
function build(){
  if(sel||!document.body)return;const lang=document.querySelector('.lang');if(!lang)return;
  const w=document.createElement('div');w.className='cur notranslate';w.title=note();
  const lab=T.lab||'Monnaie';
  w.innerHTML='<svg class="cur-i" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M14.8 9.2c-.5-.8-1.5-1.2-2.8-1.2-1.6 0-2.7.8-2.7 2 0 3 5.6 1.4 5.6 4.2 0 1.3-1.2 2.1-2.9 2.1-1.3 0-2.4-.5-3-1.4M12 6.5V8M12 16v1.5"/></svg>'+
   '<button type="button" class="cur-b" aria-haspopup="listbox" aria-expanded="false" aria-label="'+lab+'"><span class="cur-v">'+cur+'</span></button>'+
   '<ul class="cur-m" role="listbox" aria-label="'+lab+'" tabindex="-1" hidden>'+LIST.map(c=>'<li role="option" tabindex="-1" data-c="'+c+'"><b>'+c+'</b><span>'+name(c)+'</span></li>').join('')+'</ul>';
  sel=w;const btn=w.querySelector('.cur-b'),menu=w.querySelector('.cur-m');
  const opts=()=>[...menu.children];
  const close=(back)=>{if(menu.hidden)return;menu.hidden=true;btn.setAttribute('aria-expanded','false');if(back)btn.focus({preventScroll:true})};
  const open=()=>{menu.hidden=false;btn.setAttribute('aria-expanded','true');const o=opts();o.forEach(x=>x.setAttribute('aria-selected',x.dataset.c===cur?'true':'false'));const on=o.find(x=>x.dataset.c===cur);if(on){menu.scrollTop=Math.max(0,on.offsetTop-menu.clientHeight/2+on.offsetHeight/2)}};
  btn.addEventListener('click',e=>{e.stopPropagation();menu.hidden?open():close()});
  menu.addEventListener('click',e=>{const li=e.target.closest('li');if(!li)return;C.set(li.dataset.c);close(true)});
  btn.addEventListener('keydown',e=>{if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();if(menu.hidden)open();const on=opts().find(x=>x.dataset.c===cur)||menu.firstElementChild;on.focus({preventScroll:true})}});
  menu.addEventListener('keydown',e=>{const o=opts(),i=o.indexOf(document.activeElement);
    if(e.key==='ArrowDown'){e.preventDefault();o[Math.min(o.length-1,i+1)].focus()}
    else if(e.key==='ArrowUp'){e.preventDefault();o[Math.max(0,i-1)].focus()}
    else if(e.key==='Enter'||e.key===' '){e.preventDefault();if(i>=0){C.set(o[i].dataset.c);close(true)}}
    else if(e.key==='Escape'||e.key==='Tab'){close(e.key==='Escape')}});
  document.addEventListener('click',e=>{if(!w.contains(e.target))close()});
  document.addEventListener('keydown',e=>{if(e.key==='Escape')close(true)});
  lang.insertAdjacentElement('beforebegin',w);
  const st=document.createElement('style');
  st.textContent='.cur{position:relative;display:inline-flex;align-items:center;margin:0}.cur-i{position:absolute;left:11px;top:50%;margin-top:-7.5px;color:#fff;pointer-events:none;opacity:.9}'+
   '.cur-b{font:inherit;font-size:13px;font-weight:800;letter-spacing:.03em;color:#fff;background:none;border:1px solid rgba(255,255,255,.25);border-radius:999px;padding:8px 8px 8px 30px;width:96px;cursor:pointer;line-height:1.2;text-align:start}.cur-b:hover{border-color:rgba(255,255,255,.5)}'+
   '.cur-m{position:absolute;z-index:60;top:calc(100% + 8px);right:0;width:236px;max-height:min(340px,52vh);margin:0;padding:6px;list-style:none;background:#fff;color:#2a211c;border-radius:12px;box-shadow:0 14px 40px rgba(0,0,0,.3);overflow-y:auto;overscroll-behavior:contain;-webkit-overflow-scrolling:touch;scrollbar-width:thin;scrollbar-color:#b9aca3 transparent}'+
   '.cur-m[hidden]{display:none}.cur-m::-webkit-scrollbar{width:6px}.cur-m::-webkit-scrollbar-thumb{background:#c4b8af;border-radius:6px}.cur-m::-webkit-scrollbar-track{background:transparent;margin:6px 0}'+
   '.cur-m li{display:flex;align-items:baseline;gap:10px;padding:11px 12px;border-radius:8px;cursor:pointer;font-size:14px;line-height:1.25;outline:0}.cur-m li b{flex:none;width:38px;font-weight:800;letter-spacing:.03em}.cur-m li span{min-width:0;color:#6b5f57;font-size:13px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'+
   '.cur-m li:hover,.cur-m li:focus-visible{background:#F3EEE8}.cur-m li[aria-selected=true]{color:var(--acc,#8f3a1c)}.cur-m li[aria-selected=true] span{color:inherit;opacity:.8}.cur-m li[aria-selected=true]::after{content:"✓";margin-inline-start:auto;font-weight:800}'+
   'html.rtl .cur-m{right:auto;left:0}@media(max-width:600px){.cur-b{width:78px;padding:9px 2px 9px 26px;font-size:12px}.cur-i{left:9px}.cur-m{max-height:min(320px,46vh)}}';
  document.head.appendChild(st);
}
function sync(){if(sel){const v=sel.querySelector('.cur-v');if(v)v.textContent=cur;sel.title=note()}}
function load(){
  fetch('/rates.php',{credentials:'omit'}).then(r=>r.ok?r.json():Promise.reject()).then(j=>{
    if(!j||!j.rates||!(j.rates.EUR>0))throw 0;
    R={rates:j.rates,updated:j.updated,src:j.src,at:Date.now()};try{localStorage.setItem('sv-rates',JSON.stringify(R))}catch(e){}
    sync();if(cur!=='MAD')dispatchEvent(new CustomEvent('sv:cur'));
  }).catch(()=>{});
}
function init(){build();sync()}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
if(!R||Date.now()-R.at>30*60e3)load();
setInterval(()=>{if(!document.hidden&&(!R||Date.now()-R.at>30*60e3))load()},5*60e3);
})();
