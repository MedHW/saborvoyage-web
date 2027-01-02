/* Capa de datos del panel: lee lo que el servidor inyecta (SVBOOT) y guarda por la API con sesion + CSRF. */
(function(){
const B=window.SVBOOT;window.SV=B.SV;window.SV_MEDIA=B.media;window.SV_IMG=B.img;
const clone=o=>JSON.parse(JSON.stringify(o));
const S=window.Store={state:'ok',live:true,canEdit:B.role!=='viewer',role:B.role,assets:{},downloads:null};
function norm(){
  SV.acc.forEach(r=>{r.units=r.units||[];const ps=r.units.map(u=>+u.p||0).filter(Boolean);r.from=ps.length?Math.min(...ps):0;
    const all=r.units.flatMap(u=>u.ph||[]);if(!r.cover||!all.includes(r.cover))r.cover=all[0]||'';
    r.units.forEach((u,i)=>{u.ph=u.ph||[];if(!u.id)u.id='u'+(i+1)})});
  SV.exc.forEach(x=>{x.ph=x.ph||[];x.prog=x.prog||[]});
  SV.fleet.forEach(f=>{f.seats=+f.seats||3;f.bags=+f.bags||f.seats});SV.loc=SV.loc||[];SV.tarif=SV.tarif||[];SV.cal=SV.cal||{};SV.px=SV.px||{};SV.sg=SV.sg||{rules:[]};SV.rev=SV.rev||[];SV.crew=SV.crew||[];
}
norm();
let t=0;
function emit(){clearTimeout(t);t=setTimeout(()=>{norm();dispatchEvent(new CustomEvent('sv:data'))},40)}
S.emit=emit;
const byO=(a,b)=>(a.o??0)-(b.o??0)||String(a.id).localeCompare(String(b.id));
function local(kind,id,data){
  if(kind==='site'){SV.site={...SV.site,...data};return}
  if(kind==='txt'){SV.txt=clone(data);return}
  if(kind==='cal'){if(data===null)delete SV.cal[id];else SV.cal[id]=clone(data);return}
  if(kind==='sg'){SV.sg={rules:clone(data.rules||[])};return}
  if(kind==='px'){if(data===null)delete SV.px[id];else SV.px[id]=clone(data);return}
  const L=SV[kind],i=L.findIndex(x=>x.id===id);
  if(data===null){if(i>=0)L.splice(i,1);return}
  const it={...clone(data),id};if(i>=0)L[i]=it;else L.push(it);L.sort(byO);
}
async function api(method,url,body,raw){
  const h={'X-CSRF':B.csrf};if(body&&!raw)h['Content-Type']='application/json';
  const r=await fetch(url,{method,headers:h,credentials:'same-origin',body:raw?body:(body?JSON.stringify(body):undefined)});
  if(r.status===401){location.href='/login';throw new Error('auth')}
  if(!r.ok)throw new Error('http '+r.status);
  return r.json();
}
S.save=async function(kind,id,data){
  
  local(kind,id,data);emit();
  try{const d=clone(data);delete d.id;delete d.from;const r=await api('PUT','/api/doc/'+kind+'/'+encodeURIComponent(id),d);if(kind==='cal'&&r.doc){local(kind,id,r.doc);emit()}if(r&&r.ical){B.ical=Object.assign(B.ical||{},r.ical);emit()}return true}
  catch(e){return false}
};
S.patch=S.save;
S.api=api;S.setCal=(id,doc)=>{local('cal',id,doc);emit()};
S.remove=async function(kind,id){
  local(kind,id,null);emit();
  try{await api('DELETE','/api/doc/'+kind+'/'+encodeURIComponent(id));return true}catch(e){return false}
};
/* fotos: se reducen en el movil antes de enviar (una foto de 12 MB pasa a ~300 KB) */
function shrink(file,png){
  return new Promise((ok,ko)=>{
    const u=URL.createObjectURL(file),im=new Image();
    im.onload=()=>{const m=png?1200:1600,k=Math.min(1,m/Math.max(im.naturalWidth,im.naturalHeight));
      const c=document.createElement('canvas');c.width=Math.round(im.naturalWidth*k);c.height=Math.round(im.naturalHeight*k);
      c.getContext('2d').drawImage(im,0,0,c.width,c.height);URL.revokeObjectURL(u);
      c.toBlob(b=>b?ok(b):ko(new Error('encode')),png?'image/png':'image/jpeg',.82)};
    im.onerror=()=>{URL.revokeObjectURL(u);ko(new Error('image'))};im.src=u;
  });
}
S.upload=async function(file,o){
  const png=!!(o&&o.png),blob=await shrink(file,png),fd=new FormData();fd.append('file',blob,png?'logo.png':'photo.jpg');if(png)fd.append('png','1');
  const r=await api('POST','/api/upload',fd,true);return r.ref;
};
S.dropAsset=async function(ref){
  if(!/^[ap]:/.test(String(ref)))return;
  try{await api('POST','/api/media/delete',{ref})}catch(e){}
};
S.usedRefs=function(){
  const s=new Set();
  SV.acc.forEach(r=>{s.add(r.cover);r.units.forEach(u=>u.ph.forEach(p=>s.add(p)))});
  SV.exc.forEach(x=>x.ph.forEach(p=>s.add(p)));SV.fleet.forEach(f=>s.add(f.img));SV.crew.forEach(x=>s.add(x.ph));s.add(SV.site.hero);s.add(SV.site.logo);s.add(SV.site.greet);(SV.site.slides||[]).forEach(p=>s.add(p));
  return s;
};
S.downloads={save:async({filename,data})=>{const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([data],{type:'text/calendar'}));a.download=filename;document.body.appendChild(a);a.click();a.remove()}};
})();
