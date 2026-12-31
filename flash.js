/* Offres flash : un prix réduit, pour un service et une période, avec un compte à rebours facultatif.
   Les offres viennent du catalogue public (SV.flash, préparé par flash_public() dans admin/src/flash.php). Le serveur recalcule
   toujours le prix au paiement avec la même règle : la meilleure remise l'emporte, jamais de cumul avec la promotion fixe.
   Contrat avec le calendrier : Flash.of(kind, id, unit, date[, base]) → null ou {pct, until, from, to, label, id}.
   kind : acc | exc | trf | chauf. date : jour du séjour ou de la sortie. until : ISO avec heure, seulement s'il y a un compte à rebours. */
(function(g){
'use strict';
const TZ='Africa/Casablanca',MAXP=80;
const list=()=>Array.isArray(g.SV&&SV.flash)?SV.flash:[];
const today=()=>new Date().toLocaleDateString('sv-SE',{timeZone:TZ});
const live=o=>(!o.until||Date.now()<=Date.parse(o.until))&&String(o.to)>=today();
const pctOf=(o,b)=>o.mode==='fix'?(b>0?Math.max(0,Math.min(MAXP,100*(1-(+o.v)/b))):0):+o.v;
const cut=(p,pct)=>Math.round(p*(100-pct))/100;   /* même arrondi que flash_cents() côté serveur */
function best(cat,item,unit,date,base,nights,guests){
  if(!date)return null;let bo=null,bp=0;
  for(const o of list()){
    if(o.cat!==cat||!live(o)||date<o.from||date>o.to)continue;
    if(o.item&&o.item!==item)continue;
    if(cat==='acc'&&o.unit&&o.unit!==unit)continue;
    if(nights!=null&&nights<(+o.min||1))continue;
    if(guests!=null&&+o.pax>0&&guests>+o.pax)continue;
    const p=pctOf(o,base);if(p>bp+1e-9){bo=o;bp=p}
  }
  return bo?{o:bo,pct:bp}:null;
}
/* prix de base d'un jour, quand l'appelant ne le donne pas */
function baseFor(kind,id,unit,date){
  try{
    if(kind==='acc'){const r=K.findAcc(id),u=r&&(r.units||[]).find(x=>x.id===unit)||r&&r.units&&r.units[0];if(!u)return 0;
      const d=SV.px&&SV.px[id+'--'+u.id];return window.PX?PX.night(d,+u.p,date).p:+u.p}
    if(kind==='exc'){const x=K.findExc(id);return x?+x.p||0:0}
  }catch(e){}
  return 0;
}
function of(kind,id,unit,date,base){
  const b=base>0?+base:baseFor(kind,id,unit,date),h=best(kind,id||'',unit||'',date,b);
  return h?{id:h.o.id,pct:Math.round(h.pct*100)/100,until:h.o.until||'',from:h.o.from,to:h.o.to,label:h.o.label||'',mode:h.o.mode,v:+h.o.v}:null;
}
/* séjour : même forme que PX.stay, nuit par nuit (Flash.stay remplace PX.stay pour un logement) */
function stay(accId,unitId,doc,base,a,b,guests){
  const s=PX.stay(doc,base,a,b);if(!list().length)return s;
  let t=0,n=0,np=false;const N=s.nights.map(x=>{const h=best('acc',accId,unitId,x.d,x.p,s.nights.length,guests);let p=x.p,f=false;
    if(h){const q=h.o.mode==='fix'?+h.o.v:cut(x.p,+h.o.v);if(q<x.p){p=q;f=true;n++;if(h.o.np)np=true}}
    t+=p;return {d:x.d,p,k:f?'flash':x.k,f}});
  const same=N.length>0&&N.every(x=>x.p===N[0].p);
  return {nights:N,n:N.length,total:Math.round(t*100)/100,avg:N.length?Math.round(t/N.length*100)/100:0,same,flash:n,np,normal:s.total};
}
/* transfert ou chauffeur : remise en pourcentage sur le total du trajet, à la date du service */
function total(cat,item,date,price){
  const h=best(cat,item||'',  '',date,price);
  return h?{price:cut(price,h.pct),pct:h.pct,id:h.o.id}:{price,pct:0,id:''};
}
function eprice(base,date,id,promoPct,price){   /* excursion : renvoie null si l'offre ne bat pas la promotion */
  const h=best('exc',id,'',date,base);if(!h||!(h.pct>promoPct+1e-9))return null;
  const p=h.o.mode==='fix'?+h.o.v:cut(base,+h.o.v);return p<price?{price:p,pct:Math.round(100*(1-p/base)*100)/100,id:h.o.id}:null;
}
/* nuit à partir de (cartes) : le prix d'une nuit à la date d, remisé s'il y a une offre */
function night(accId,unitId,p,d){const h=best('acc',accId,unitId,d,p);if(!h)return p;const q=h.o.mode==='fix'?+h.o.v:cut(p,+h.o.v);return q<p?q:p}
/* conditions de l'offre pour un séjour : [{k,t}] (tr, fam, np) si l'offre s'applique ; sinon l'indice qui l'explique (min, pax) */
function notes(accId,unitId,a,b,guests){
  const N=Math.max(1,Math.round((Date.parse(b)-Date.parse(a))/864e5)),seen={},out=[];
  for(let i=0;i<N;i++){const d=new Date(Date.parse(a)+i*864e5).toISOString().slice(0,10),h=best('acc',accId,unitId,d,1e9,N,guests);
    if(!h){const w=best('acc',accId,unitId,d,1e9);if(w&&!seen['x'+w.o.id]){seen['x'+w.o.id]=1;
      if(+w.o.min>N)out.push({k:'min',t:T('Séjour de {n} nuits minimum').replace('{n}',w.o.min)});
      else if(guests!=null&&+w.o.pax>0&&guests>+w.o.pax)out.push({k:'pax',t:T("Jusqu'à")+' '+w.o.pax+' '+T('personnes')})}}
    else if(!seen[h.o.id]){seen[h.o.id]=1;
      if(+h.o.min>1)out.push({k:'min',t:T('Séjour de {n} nuits minimum').replace('{n}',h.o.min)});
      if(h.o.tr)out.push({k:'tr',t:T('Transfert aller-retour offert (aéroport ou gare)')});
      if(h.o.fam)out.push({k:'fam',t:T('Offre réservée aux familles et aux couples mariés')});
      if(h.o.np)out.push({k:'np',t:T('Offre non cumulable avec les codes promo')})}}
  return out;
}
g.Flash={of,stay,total,eprice,night,notes,list:()=>list().filter(live),live};

/* ---------- affichage : bandeau qui défile + tiroir par catégorie ---------- */
const E=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const T=s=>window.I18N?I18N.t(s):s;
const LOC=()=>window.I18N&&I18N.LOC||'fr-FR';
const PRE=(location.pathname.match(/^\/(en|es|ar|de|ru|zh|ja|ko)(?=\/|$)/)||[''])[0];
const CAT={acc:'Logements',exc:'Excursions',trf:'Transferts',chauf:'Voiture avec chauffeur privé'};
const CHIP={acc:'Logements',exc:'Excursions',trf:'Transferts',chauf:'Chauffeur privé'};
const BOLT='<svg viewBox="0 0 24 24" width="13" height="13" fill="currentColor" aria-hidden="true"><path d="M13 2 4 14h6l-1 8 9-12h-6z"/></svg>';
const IMG={chauf:'img/chauffeur-prive-v2.jpg',trf:'img/accueil-chauffeur-v2.jpg'};
const th=u=>/(^|\/)img\/[^\/]+\.jpg$/.test(u)?u.replace(/img\/([^\/]+)$/,'img/th/$1'):u;
function info(o){if(!g.K)return null;
  let t='',h='',im='';
  if(o.cat==='acc'){const r=K.findAcc(o.item);if(!r)return null;const u=(r.units||[]).find(x=>x.id===o.unit);t=r.name+(u&&u.n?' · '+u.n:'');h='logement/'+r.id;im=K.img((u&&u.ph&&u.ph[0])||r.cover)}
  else if(o.cat==='exc'){const x=K.findExc(o.item);if(!x)return null;t=x.n;h='excursion/'+x.id;im=K.img((x.ph||[])[0])}
  else if(o.cat==='trf'){const v=(SV.fleet||[]).find(f=>f.id===o.item);t=v?v.n:T('Transferts');h='transferts';im=IMG.trf}
  else{t=T('Voiture avec chauffeur privé');h='chauffeur-prive';im=IMG.chauf}
  if(o.img)im=/^\//.test(o.img)?o.img:(/^img\//.test(o.img)?o.img:K.img(o.img));
  return {t:t,st:(o.cat==='acc'?(K.findAcc(o.item)||{}).name:'')||t,lb:o.label||'',href:PRE+'/'+h,img:im,cat:o.cat};
}
function when(o){
  try{const f=new Intl.DateTimeFormat(LOC(),{day:'numeric',month:'short',timeZone:'UTC'}),a=new Date(o.from+'T12:00:00Z'),b=new Date(o.to+'T12:00:00Z');
    return o.from===o.to?f.format(a):f.formatRange(a,b)}catch(e){return o.from+' – '+o.to}
}
function offer(o){   /* prix ou pourcentage : un prix fixe annonce le prix, avec le pourcentage de réduction quand le prix de base est connu (excursions) */
  if(o.mode!=='fix')return '<b class="fl-p">−'+(+o.v)+' %</b>';
  let pc='';
  try{const x=o.cat==='exc'&&g.K?K.findExc(o.item):null,b=x?(+x.g>0?+x.g:+x.p):0;if(b>+o.v)pc='<b class="fl-pc notranslate">−'+Math.round(100*(1-(+o.v)/b))+' %</b>'}catch(e){}
  return '<b class="fl-p">'+K.money(+o.v)+(o.cat==='acc'?' <i class="fl-pn">'+T('/ nuit')+'</i>':'')+'</b>'+pc;
}
function perks(o){   /* conditions de l'offre : courtes, traduites */
  const a=[];if(+o.min>1)a.push(o.min+' '+T('nuits minimum'));if(+o.pax>0)a.push(T("Jusqu'à")+' '+o.pax+' '+T('personnes'));if(o.tr)a.push(T('Transferts inclus'));if(o.fam)a.push(T('Familles et couples mariés'));
  return a.join(' · ');
}
const web=o=>o.web?'<span class="fl-web">'+T('Exclusif sur le site')+'</span>':'';
function unitTxt(n,u){try{return new Intl.NumberFormat(LOC(),{style:'unit',unit:u,unitDisplay:'narrow'}).format(n)}catch(e){return n+u[0]}}
function clock(o){
  if(!o.until)return '';const ms=Date.parse(o.until)-Date.now();if(ms<=0)return '';
  const s=Math.floor(ms/1e3),d=Math.floor(s/86400),h=Math.floor(s%86400/3600),m=Math.floor(s%3600/60),x=s%60,p=n=>String(n).padStart(2,'0');
  return (d?unitTxt(d,'day')+' ':'')+p(h)+':'+p(m)+':'+p(x);
}
const cd=o=>o.until?'<span class="fl-cd" data-fl-until="'+E(o.until)+'">'+E(clock(o))+'</span>':'';
let OFF=[],open=false,chip='all',timer=0,last='';
function collect(){OFF=list().filter(live).map(o=>({o,i:info(o)})).filter(x=>x.i).sort((a,b)=>(a.o.until?Date.parse(a.o.until):9e15)-(b.o.until?Date.parse(b.o.until):9e15)||String(a.o.from).localeCompare(b.o.from))}
let cur=0,rot=0,hold=false;
/* bandeau : une offre à la fois, elle entre par la droite, marque une pause au centre, puis sort par la gauche (miroir en arabe) */
function show(n,first){
  const els=[...document.querySelectorAll('#flashband .fl-i')];if(!els.length)return;
  const prev=els[cur],nx=els[n%els.length];
  if(!first&&prev&&prev!==nx){prev.classList.remove('on');prev.classList.add('gone');
    setTimeout(()=>{prev.style.transition='none';prev.classList.remove('gone');void prev.offsetWidth;prev.style.transition=''},1100)}
  cur=n%els.length;nx.classList.remove('gone');nx.classList.add('on');
  els.forEach(e=>{const a=e===nx;e.tabIndex=a?0:-1;e.setAttribute('aria-hidden',a?'false':'true')});
}
function spin(){
  clearInterval(rot);rot=0;
  if(OFF.length>1)rot=setInterval(()=>{if(!hold&&!document.hidden)show(cur+1)},5200);
}
function band(){
  const el=document.getElementById('flashband');if(!el)return;
  if(!OFF.length){el.hidden=true;el.innerHTML='';last='';clearInterval(rot);document.documentElement.classList.remove('has-fb');return}
  const it=OFF.map(x=>'<a class="fl-i" href="'+E(x.i.href)+'"><img class="fl-md" src="'+E(th(x.i.img))+'" data-o="'+E(x.i.img)+'" alt="" decoding="async" onerror="if(this.dataset.o&&this.src.indexOf(this.dataset.o)<0)this.src=this.dataset.o"><span class="fl-t notranslate">'+E(x.i.st)+'</span><span class="fl-w notranslate">'+E(when(x.o))+'</span>'+offer(x.o)+cd(x.o)+'</a>').join('');
  const html='<button type="button" class="fl-l" data-fl-open aria-haspopup="dialog" aria-label="'+T('Opportunités flash')+'"><span>'+T('Opportunités flash')+'</span><span class="fl-sh notranslate" aria-hidden="true">Flash</span></button><div class="fl-tw"><div class="fl-st">'+it+'</div></div><button type="button" class="fl-r" data-fl-open aria-haspopup="dialog"><span>'+T('Voir tout')+'</span><em>'+OFF.length+'</em></button>';
  if(html!==last){el.innerHTML=html;last=html;if(cur>=OFF.length)cur=0;show(cur,true);spin();
    const tw=el.querySelector('.fl-tw');tw.addEventListener('mouseenter',()=>hold=true);tw.addEventListener('mouseleave',()=>hold=false);tw.addEventListener('focusin',()=>hold=true);tw.addEventListener('focusout',()=>hold=false)}
  el.hidden=false;document.documentElement.classList.add('has-fb');
}
function drawer(){
  const cats=Object.keys(CAT).filter(c=>OFF.some(x=>x.o.cat===c));if(!cats.includes(chip)&&chip!=='all')chip='all';
  const rows=OFF.filter(x=>chip==='all'||x.o.cat===chip);
  const h='<div class="fl-sc" data-fl-close></div><aside class="fl-dw" role="dialog" aria-modal="true" aria-labelledby="fl-h"><header><h2 id="fl-h">'+T('Opportunités flash')+'</h2><button type="button" class="fl-x" data-fl-close aria-label="'+T('Fermer')+'">×</button></header>'
   +(cats.length>1?'<div class="fl-ch" role="group">'+['all',...cats].map(c=>'<button type="button" data-fl-chip="'+c+'" aria-pressed="'+(c===chip)+'" class="'+(c===chip?'on':'')+'">'+T(c==='all'?'Tout':CHIP[c])+'<em>'+(c==='all'?OFF.length:OFF.filter(x=>x.o.cat===c).length)+'</em></button>').join('')+'</div>':'')
   +'<div class="fl-ls">'+rows.map((x,k)=>'<a class="fl-o" href="'+E(x.i.href)+'" style="--k:'+k+'"><span class="fl-im" style="background-image:url(&quot;'+E(x.i.img)+'&quot;)"></span><span class="fl-bd"><b class="notranslate">'+E(x.i.t)+'</b><small class="notranslate">'+E((x.i.lb?x.i.lb+' · ':'')+when(x.o))+'</small><span class="fl-pr">'+offer(x.o)+web(x.o)+'</span>'+(perks(x.o)?'<small class="fl-pk">'+E(perks(x.o))+'</small>':'')+(x.o.until?'<span class="fl-ct">'+T('Se termine dans')+' '+cd(x.o)+'</span>':'')+'</span></a>').join('')+'</div></aside>';
  const el=document.getElementById('fl-drawer');if(el)el.innerHTML=h;
}
/* la bande reste sous l'en-tête collant : on mesure l'en-tête */
function pin(){const h=document.querySelector&&document.querySelector('header.top');if(h)document.documentElement.style.setProperty('--fl-top',h.offsetHeight+'px')}
addEventListener('resize',pin);
function ensure(){pin();
  if(!document.getElementById('flashband')){const m=document.getElementById('view');if(m)m.parentNode.insertBefore(Object.assign(document.createElement('div'),{id:'flashband',hidden:true}),m)}
  if(!document.getElementById('fl-drawer'))document.body.appendChild(Object.assign(document.createElement('div'),{id:'fl-drawer',className:'fl-dr'}));
}
function setOpen(v){
  open=v;const el=document.getElementById('fl-drawer');if(!el)return;
  if(v){drawer();el.classList.add('on');document.documentElement.classList.add('fl-lock');const b=el.querySelector('.fl-x');b&&b.focus()}
  else{el.classList.remove('on');document.documentElement.classList.remove('fl-lock')}
}
function tick(){
  let dead=false;
  document.querySelectorAll('[data-fl-until]').forEach(e=>{const t=clock({until:e.dataset.flUntil});if(!t)dead=true;else if(e.textContent!==t)e.textContent=t});
  if(dead){collect();band();if(open)drawer();dispatchEvent(new CustomEvent('sv:data'))}
}
function render(){ensure();collect();band();if(open)drawer();tick()}
document.addEventListener('click',e=>{
  const o=e.target.closest('[data-fl-open]');if(o){e.preventDefault();setOpen(true);return}
  if(e.target.closest('[data-fl-close]')){setOpen(false);return}
  const c=e.target.closest('[data-fl-chip]');if(c){chip=c.dataset.flChip;drawer();const b=document.querySelector('[data-fl-chip="'+chip+'"]');b&&b.focus();return}
  if(e.target.closest('.fl-o'))setOpen(false);
});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&open){setOpen(false);const b=document.querySelector('.fl-l');b&&b.focus()}});
addEventListener('sv:data',render);addEventListener('sv:nav',()=>{if(open)setOpen(false)});
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',render);else render();
timer=setInterval(tick,1000);
/* la langue se change sans recharger : on redessine les textes traduits */
addEventListener('sv:lang',()=>{last='';render()});
})(window);
