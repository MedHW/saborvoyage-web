/* Prix des nuits : un prix par jour (priorité 1), sinon la saison qui couvre la date (priorité 2), sinon le prix de base.
   Même règle dans le site, dans l'admin (copie dans admin/assets/px.js, à garder identique) et sur le serveur (admin/src/booking.php). */
(function(g){
const pad=n=>String(n).padStart(2,'0');
const addD=(s,n)=>{const d=new Date(s+'T12:00:00Z');d.setUTCDate(d.getUTCDate()+n);return d.getUTCFullYear()+'-'+pad(d.getUTCMonth()+1)+'-'+pad(d.getUTCDate())};
function on(s,d){
  if(!s||!s.a||!s.b)return false;
  if(s.yr){const m=d.slice(5),a=s.a.slice(5),b=s.b.slice(5);return a<=b?(m>=a&&m<=b):(m>=a||m<=b)}
  return d>=s.a&&d<=s.b;
}
/* la nuit du jour d : {p, k:'day'|'season'|'base', s} */
function night(doc,base,d){
  doc=doc||{};
  const o=doc.days&&+doc.days[d];if(o>0)return {p:o,k:'day'};
  const ss=doc.seasons||[];
  for(let i=ss.length-1;i>=0;i--)if(on(ss[i],d)&&+ss[i].p>0)return {p:+ss[i].p,k:'season',s:ss[i]};
  return {p:+base||0,k:'base'};
}
/* séjour du jour a (arrivée) au jour b (départ, non compris) */
function stay(doc,base,a,b){
  const L=[];let t=0;
  for(let d=a,i=0;d<b&&i<400;d=addD(d,1),i++){const n=night(doc,base,d);L.push({d,p:n.p,k:n.k});t+=n.p}
  const same=L.length>0&&L.every(x=>x.p===L[0].p);
  return {nights:L,n:L.length,total:Math.round(t*100)/100,avg:L.length?Math.round(t/L.length*100)/100:0,same};
}
g.PX={night,stay,on,addD};
})(window);
