/* Capa de datos del sitio publico. Los datos de arranque vienen de data.js; en cuanto el servidor
   (admin.saborvoyage.com/api/catalogue) responde, sustituyen a los de arranque y se avisa con 'sv:data'. */
(function(){
const SV=window.SV;
const API=window.SV_API=/^essai\./i.test(location.hostname)?'https://admin-essai.saborvoyage.com':'https://admin.saborvoyage.com';   // el sitio de pruebas habla con su propio admin
window.SV_MEDIA=API+'/uploads/';
const S=window.Store={state:'wait',live:false};
function norm(){
  SV.acc.forEach(r=>{r.units=r.units||[];const ps=r.units.map(u=>+u.p||0).filter(Boolean);r.from=ps.length?Math.min(...ps):0;
    const all=r.units.flatMap(u=>u.ph||[]);if(!r.cover||!all.includes(r.cover))r.cover=all[0]||'';
    r.units.forEach((u,i)=>{u.ph=u.ph||[];if(!u.id)u.id='u'+(i+1)})});
  SV.exc.forEach(x=>{x.ph=x.ph||[];x.prog=x.prog||[]});
  SV.fleet.forEach(f=>{f.seats=+f.seats||3;f.bags=+f.bags||f.seats});SV.loc=SV.loc||[];SV.tarif=SV.tarif||[];SV.cal=SV.cal||{};SV.px=SV.px||{};SV.rev=SV.rev||[];
  /* même « à partir de » partout (cartes, fiche, carte des logements) : la nuit libre la moins chère du mois */
  if(window.Avail&&window.PX)SV.acc.forEach(r=>{r.from=Avail.from(r).p||r.from});
}
['acc','exc','fleet'].forEach(k=>SV[k].forEach((x,i)=>{if(x.o==null)x.o=i}));
norm();
let t=0;
function emit(){clearTimeout(t);t=setTimeout(()=>{norm();dispatchEvent(new CustomEvent('sv:data'))},40)}
S.emit=emit;
fetch(API+'/api/catalogue',{credentials:'omit'}).then(r=>r.ok?r.json():Promise.reject()).then(d=>{
  /* solo se acepta si trae contenido: una base vacia no debe borrar la web */
  if(!d||!Array.isArray(d.acc)||!d.acc.length)throw 0;
  ['acc','exc','fleet','loc','tarif'].forEach(k=>{if(Array.isArray(d[k])&&(d[k].length||k==='loc'))SV[k]=d[k]});
  if(d.txt&&typeof d.txt==='object')SV.txt=d.txt;
  if(d.site&&typeof d.site==='object')SV.site={...SV.site,...d.site};
  SV.cal=d.cal&&!Array.isArray(d.cal)?d.cal:{};
  SV.px=d.px&&!Array.isArray(d.px)?d.px:{};
  SV.rev=Array.isArray(d.rev)?d.rev:[];
  S.live=true;S.state='ok';emit();
}).catch(()=>{S.state='off'});
})();
