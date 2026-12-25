/* DGM : confirmation avant chaque décision, envoi unique, et calendrier commun de l'équipe (svcal.js). */
(()=>{
let dlg=null;
function ask(b,go){
  if(!dlg){dlg=document.createElement('dialog');dlg.className='dg-dlg';dlg.innerHTML='<h3></h3><p></p><div><button type="button" class="sv-btn ghost" data-no>Retour</button><button type="button" class="sv-btn" data-yes></button></div>';document.body.appendChild(dlg);
    dlg.addEventListener('click',e=>{if(e.target===dlg||e.target.closest('[data-no]'))dlg.close()})}
  dlg.querySelector('h3').textContent=b.dataset.ask;dlg.querySelector('p').textContent=b.dataset.say||'';
  const y=dlg.querySelector('[data-yes]');y.textContent=b.dataset.yes||'Confirmer';y.classList.toggle('danger',b.classList.contains('danger'));
  y.onclick=()=>{dlg.close();go()};dlg.showModal();
}
document.addEventListener('submit',e=>{
  const f=e.target,b=e.submitter;
  if(!f.closest('.dg'))return;
  if(f.dataset.sent){e.preventDefault();return}
  if(b&&b.dataset.ask&&!f.dataset.ok){e.preventDefault();ask(b,()=>{f.dataset.ok='1';f.requestSubmit(b)});return}
  if(f.method==='post'){f.dataset.sent='1';setTimeout(()=>f.querySelectorAll('button').forEach(x=>x.disabled=true),0)}
});
addEventListener('pageshow',e=>{if(e.persisted)document.querySelectorAll('.dg form').forEach(f=>{delete f.dataset.sent;delete f.dataset.ok;f.querySelectorAll('button').forEach(x=>x.disabled=false)})});
const el=document.getElementById('dg-cal');
if(el&&window.SVCal){
  SVCal.mount(el,{lang:document.documentElement.lang||'fr',date:el.dataset.today,view:matchMedia('(max-width:720px)').matches?'week':'month',
    load:(from,to)=>fetch('/modifications/cal.json?from='+from+'&to='+to,{credentials:'same-origin'}).then(r=>{if(!r.ok)throw new Error(r.status);return r.json()}).then(j=>j.ev),
    actions:ev=>'<button type="button" class="sv-btn" data-act="open">'+(ev.mod&&ev.mod.st==='wait'?'Traiter la demande':'Voir le fil')+'</button>',
    onAction:(n,ev)=>{if(n==='open')location.href='/modifications/'+encodeURIComponent(ev.ref)}});
}
})();
