/* Monnaie d'affichage. La base de TOUT est le dirham (MAD) : prix, paiement Payzone et factures.
   Le client peut voir les prix convertis dans sa monnaie, à titre indicatif : taux du jour récupérés par /rates.php
   (cache serveur 30 min, cache navigateur 30 min). Sans taux fiable, on affiche les dirhams seuls, jamais un taux inventé. */
(function(){
const L=document.documentElement.lang||'fr';
const LOC={fr:'fr-FR',en:'en-GB',es:'es-ES',ar:'ar-MA-u-nu-latn'}[L]||'fr-FR';
const LIST=['MAD','EUR','USD','GBP','CAD','CHF','AUD','AED','SAR','QAR','KWD','SEK','NOK','DKK','JPY','CNY','TRY'];
const T={
  fr:{lab:'Monnaie',note:(r,d,x)=>'Prix en dirhams (MAD). Conversion indicative au taux du '+d+' ('+x+') : le paiement et la facture sont toujours en MAD.',only:'Prix en dirhams (MAD). Le paiement et la facture sont en MAD.'},
  en:{lab:'Currency',note:(r,d,x)=>'Prices are in Moroccan dirhams (MAD). Conversion is indicative, at the rate of '+d+' ('+x+'): payment and invoice are always in MAD.',only:'Prices are in Moroccan dirhams (MAD). Payment and invoice are in MAD.'},
  es:{lab:'Moneda',note:(r,d,x)=>'Precios en dírhams (MAD). Conversión orientativa al cambio del '+d+' ('+x+'): el pago y la factura son siempre en MAD.',only:'Precios en dírhams (MAD). El pago y la factura son en MAD.'},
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
  const w=document.createElement('label');w.className='cur notranslate';w.title=note();
  w.innerHTML='<span class="cur-l">'+(T.lab||'Monnaie')+'</span><svg class="cur-i" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M14.8 9.2c-.5-.8-1.5-1.2-2.8-1.2-1.6 0-2.7.8-2.7 2 0 3 5.6 1.4 5.6 4.2 0 1.3-1.2 2.1-2.9 2.1-1.3 0-2.4-.5-3-1.4M12 6.5V8M12 16v1.5"/></svg><select aria-label="'+(T.lab||'Monnaie')+'">'+LIST.map(c=>'<option value="'+c+'"'+(c===cur?' selected':'')+' title="'+name(c)+'">'+c+'</option>').join('')+'</select>';
  sel=w.querySelector('select');sel.addEventListener('change',()=>C.set(sel.value));
  lang.insertAdjacentElement('beforebegin',w);
  const st=document.createElement('style');
  st.textContent='.cur{position:relative;display:inline-flex;align-items:center;margin:0}.cur-l{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}.cur-i{position:absolute;left:11px;top:50%;margin-top:-7.5px;color:#fff;pointer-events:none;opacity:.9}.cur select{font:inherit;font-size:13px;font-weight:800;letter-spacing:.03em;color:#fff;background:none;border:1px solid rgba(255,255,255,.25);border-radius:999px;padding:8px 8px 8px 30px;width:96px;cursor:pointer;line-height:1.2}.cur select:hover{border-color:rgba(255,255,255,.5)}.cur select option{color:#222;background:#fff}@media(max-width:600px){.cur select{width:78px;padding:9px 2px 9px 26px;font-size:12px}.cur-i{left:9px}}';
  document.head.appendChild(st);
}
function sync(){if(sel){sel.value=cur;sel.parentNode.title=note()}}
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
