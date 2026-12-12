/* Data layer: the site renders from window.SV. Defaults come from data.js; once the
   artifact database answers, its documents replace them and 'sv:data' fires. */
(function(){
const SV=window.SV;
const clone=o=>JSON.parse(JSON.stringify(o));
const S=window.Store={db:null,user:null,assets:null,downloads:null,canEdit:false,live:false,state:'wait'};
function norm(){
  SV.acc.forEach(r=>{r.units=r.units||[];const ps=r.units.map(u=>+u.p||0).filter(Boolean);r.from=ps.length?Math.min(...ps):0;
    const all=r.units.flatMap(u=>u.ph||[]);if(!r.cover||!all.includes(r.cover))r.cover=all[0]||'';
    r.units.forEach((u,i)=>{u.ph=u.ph||[];if(!u.id)u.id='u'+(i+1)})});
  SV.exc.forEach(x=>{x.ph=x.ph||[];x.prog=x.prog||[]});
  SV.fleet.forEach(f=>{f.seats=+f.seats||3;f.bags=+f.bags||f.seats});SV.loc=SV.loc||[];SV.tarif=SV.tarif||[];
}
['acc','exc','fleet'].forEach(k=>SV[k].forEach((x,i)=>{if(x.o==null)x.o=i}));
norm();
let t=0;
function emit(){clearTimeout(t);t=setTimeout(()=>{norm();dispatchEvent(new CustomEvent('sv:data'))},40)}
S.emit=emit;
const byO=(a,b)=>(a.o??0)-(b.o??0)||String(a.id).localeCompare(String(b.id));
function sub(kind){
  S.db.collection(kind).onSnapshot(q=>{
    SV[kind]=q.docs.map(d=>({...clone(d.data()),id:d.id})).sort(byO);emit();
  },()=>{});
}
function start(db){
  S.db=db;let subbed=false;
  const timer=setTimeout(()=>{if(S.state==='wait'){S.state='slow';emit()}},10000);
  db.doc('site/main').onSnapshot(s=>{
    if(s.exists){
      const d=clone(s.data());SV.site={...SV.site,...d};
      if(d.seeded&&!subbed){subbed=true;S.live=true;['acc','exc','fleet','loc'].forEach(sub);
        db.collection('tarif').onSnapshot(q=>{q.docs.forEach(x=>{const i=SV.tarif.findIndex(t=>t.id===x.id),it={...clone(x.data()),id:x.id};if(i>=0)SV.tarif[i]=it;else SV.tarif.push(it)});emit()},()=>{});
        db.collection('cal').onSnapshot(q=>{const c={};q.docs.forEach(x=>c[x.id]=clone(x.data()));SV.cal=c;emit()},()=>{});}
      emit();
    }
    if(!s.metadata.fromCache){clearTimeout(timer);S.state='ok';emit()}
  },()=>{clearTimeout(timer);S.state='off';emit()});
}
const C=window.claude;
if(C&&C.use){
  C.use('db').then(db=>{if(db)start(db);else{S.state='off';emit()}}).catch(()=>{S.state='off';emit()});
  C.use('user').then(async u=>{S.user=u;S.canEdit=!!(u&&await u.canEdit());emit()}).catch(()=>{});
  C.use('assets').then(a=>{S.assets=a;emit()}).catch(()=>{});
  C.use('downloads').then(d=>{S.downloads=d;emit()}).catch(()=>{});
}else S.state='off';

/* writes: change the screen first, then the database. Resolves true when stored. */
function local(kind,id,data){
  if(kind==='site'){SV.site={...SV.site,...data};return}
  if(kind==='cal'){SV.cal[id]=clone(data);return}
  const L=SV[kind],i=L.findIndex(x=>x.id===id);
  if(data===null){if(i>=0)L.splice(i,1);return}
  const it={...clone(data),id};if(i>=0)L[i]=it;else L.push(it);L.sort(byO);
}
S.save=async function(kind,id,data){
  local(kind,id,data);emit();
  if(!S.db||!S.live)return false;
  try{await S.db.doc(kind+'/'+id).set(clone(data));return true}catch(e){return false}
};
S.patch=async function(kind,id,data){
  if(!S.db||!S.live)return false;
  try{await S.db.doc(kind+'/'+id).update(data);return true}catch(e){return false}
};
S.remove=async function(kind,id){
  local(kind,id,null);emit();
  if(!S.db||!S.live)return false;
  try{await S.db.doc(kind+'/'+id).delete();return true}catch(e){return false}
};
/* photos: shrink on the phone before sending, so a 12 MB camera file becomes ~300 KB */
function shrink(file){
  return new Promise((ok,ko)=>{
    const u=URL.createObjectURL(file),im=new Image();
    im.onload=()=>{const m=1600,k=Math.min(1,m/Math.max(im.naturalWidth,im.naturalHeight));
      const c=document.createElement('canvas');c.width=Math.round(im.naturalWidth*k);c.height=Math.round(im.naturalHeight*k);
      c.getContext('2d').drawImage(im,0,0,c.width,c.height);URL.revokeObjectURL(u);
      c.toBlob(b=>b?ok(b):ko(new Error('encode')),'image/jpeg',.82)};
    im.onerror=()=>{URL.revokeObjectURL(u);ko(new Error('image'))};im.src=u;
  });
}
S.upload=async function(file){
  if(!S.assets)throw {code:'not_granted'};
  const blob=await shrink(file);
  const r=await S.assets.upload(blob,{type:'image/jpeg'});
  return 'a:'+r.id;
};
S.dropAsset=async function(ref){
  if(!S.assets||!String(ref).startsWith('a:'))return;
  try{await S.assets.delete(ref.slice(2))}catch(e){}
};
S.usedRefs=function(){
  const s=new Set();
  SV.acc.forEach(r=>{s.add(r.cover);r.units.forEach(u=>u.ph.forEach(p=>s.add(p)))});
  SV.exc.forEach(x=>x.ph.forEach(p=>s.add(p)));SV.fleet.forEach(f=>s.add(f.img));s.add(SV.site.hero);
  return s;
};
})();
