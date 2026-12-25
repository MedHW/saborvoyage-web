/* Trajets de la carte des logements, calculés dans le navigateur sur les vraies rues d'OpenStreetMap (données ODbL).
   StaysWays.find({lat,lng},{lat,lng}) → {c:[[lng,lat]…],km,min} ou null si l'un des deux points sort des zones couvertes.
   Le fichier de la zone (img/rues/<zone>.json, ~300 Ko compressé) n'est demandé qu'à l'ouverture d'une fiche ; aucun service extérieur.
   Format : noeuds et tronçons en écart signé, base 32 (même codage que les « encoded polylines »).
   Tronçon : départ, arrivée, vitesse×4 + voie privée×2 + sens unique, longueur en mètres, nombre de points intermédiaires, points. */
(()=>{
const DIR=(window.SV_IMG||'')+'img/rues/',REV='1';
const ZONES=[['marrakech',31.52,-8.10,31.70,-7.90],['nord',35.10,-6.05,35.86,-4.95]];/* sud, ouest, nord, est */
const NEAR=600;/* au-delà de cette distance (m) d'une rue, on ne prétend pas connaître le trajet */
const nets={},Q=Math.PI/180;

function decode(j){
  let s=j.nodes,i=0;
  const next=()=>{let r=0,k=0,b;do{b=s.charCodeAt(i++)-63;r|=(b&31)<<k;k+=5}while(b>=32);return r&1?~(r>>1):r>>1};
  const n=j.n,m=j.e,x=new Float64Array(n),y=new Float64Array(n);
  for(let k=0,a=0,b=0;k<n;k++){y[k]=(a+=next())/1e5;x[k]=(b+=next())/1e5}
  s=j.edges;i=0;
  const E=[],deg=new Int32Array(n+1);
  for(let k=0,p=0;k<m;k++){
    const a=p+=next(),b=a+next(),v=next(),L=next(),c=next(),P=[[x[a],y[a]]];
    for(let q=0,la=Math.round(y[a]*1e5),lo=Math.round(x[a]*1e5);q<c;q++){la+=next();lo+=next();P.push([lo/1e5,la/1e5])}
    P.push([x[b],y[b]]);
    E.push({a,b,one:v&1,pv:v>>1&1,L,t:L/((v>>2)/3.6),P});deg[a]++;if(!(v&1))deg[b]++}
  /* sorties de chaque croisement : ±(tronçon+1), négatif à contre-sens de la saisie */
  const at=new Int32Array(n+1);for(let k=0;k<n;k++)at[k+1]=at[k]+deg[k];
  const out=new Int32Array(at[n]),w=at.slice();
  E.forEach((e,k)=>{out[w[e.a]++]=k+1;if(!e.one)out[w[e.b]++]=-(k+1)});
  return {n,E,at,out}}
function net(z){return nets[z]||(nets[z]=fetch(DIR+z+'.json?v='+REV).then(r=>{if(!r.ok)throw new Error('rues');return r.json()}).then(decode).catch(e=>{delete nets[z];throw e}))}

/* point de la rue la plus proche ; une voie privée ne l'emporte que si elle est nettement plus près */
function snap(N,p){
  const kx=111320*Math.cos(p.lat*Q),ky=110950;let best=null,bd=Infinity;
  N.E.forEach((e,k)=>{for(let i=1;i<e.P.length;i++){
    const ax=(e.P[i-1][0]-p.lng)*kx,ay=(e.P[i-1][1]-p.lat)*ky,dx=(e.P[i][0]-p.lng)*kx-ax,dy=(e.P[i][1]-p.lat)*ky-ay;
    const l=dx*dx+dy*dy,t=l?Math.max(0,Math.min(1,-(ax*dx+ay*dy)/l)):0,X=ax+t*dx,Y=ay+t*dy,d=X*X+Y*Y;
    if(d<NEAR*NEAR){const w=(Math.sqrt(d)+(e.pv?90:0))**2;if(w<bd){bd=w;best={k,i,t}}}}});
  if(!best)return null;
  const e=N.E[best.k],A=e.P[best.i-1],B=e.P[best.i];let s=0,all=0;
  for(let i=1;i<e.P.length;i++){const l=Math.hypot((e.P[i][0]-e.P[i-1][0])*kx,(e.P[i][1]-e.P[i-1][1])*ky);if(i<best.i)s+=l;else if(i===best.i)s+=l*best.t;all+=l}
  best.f=all?s/all:0;best.p=[A[0]+(B[0]-A[0])*best.t,A[1]+(B[1]-A[1])*best.t];return best}

const TURN=2;/* secondes perdues à chaque croisement */
function route(N,a,b){
  const s=snap(N,a),g=snap(N,b);if(!s||!g)return null;
  const S=N.E[s.k],G=N.E[g.k],cost=new Float64Array(N.n).fill(Infinity),from=new Int32Array(N.n),H=[];
  const push=(c,n)=>{let i=H.push([c,n])-1;while(i){const p=(i-1)>>1;if(H[p][0]<=c)break;H[i]=H[p];i=p}H[i]=[c,n]};
  const pop=()=>{const r=H[0],l=H.pop();if(H.length){let i=0;for(;;){let c=2*i+1;if(c>=H.length)break;if(c+1<H.length&&H[c+1][0]<H[c][0])c++;if(H[c][0]>=l[0])break;H[i]=H[c];i=c}H[i]=l}return r};
  const seed=(n,c)=>{if(c<cost[n]){cost[n]=c;from[n]=0;push(c,n)}};
  seed(S.b,S.t*(1-s.f));if(!S.one)seed(S.a,S.t*s.f);
  /* arrivée sur le même tronçon : trajet direct */
  let best=Infinity,end=-1;
  if(s.k===g.k&&(g.f>=s.f||!S.one)){best=S.t*Math.abs(g.f-s.f);end=-2}
  while(H.length){
    const [c,n]=pop();if(c>=best)break;if(c>cost[n])continue;
    if(n===G.a){const t=c+G.t*g.f;if(t<best){best=t;end=n}}
    if(n===G.b&&!G.one){const t=c+G.t*(1-g.f);if(t<best){best=t;end=n}}
    for(let i=N.at[n];i<N.at[n+1];i++){const o=N.out[i],e=N.E[Math.abs(o)-1],m=o>0?e.b:e.a,t=c+e.t+TURN;if(t<cost[m]){cost[m]=t;from[m]=o;push(t,m)}}}
  if(end===-1)return null;
  let m=0;const c=[s.p],add=(P,rev)=>{for(const q of rev?P.slice().reverse():P){const l=c[c.length-1];if(q[0]!==l[0]||q[1]!==l[1])c.push(q)}};
  if(end===-2){m=S.L*Math.abs(g.f-s.f);add(g.f>=s.f?S.P.slice(s.i,g.i):S.P.slice(g.i,s.i),g.f<s.f)}
  else{
    const steps=[];let n=end;while(from[n]){const o=from[n],e=N.E[Math.abs(o)-1];steps.push(o);n=o>0?e.a:e.b}
    if(n===S.b&&(S.one||cost[n]===S.t*(1-s.f))){m+=S.L*(1-s.f);add(S.P.slice(s.i))}else{m+=S.L*s.f;add(S.P.slice(0,s.i),true)}
    steps.reverse().forEach(o=>{const e=N.E[Math.abs(o)-1];m+=e.L;add(e.P,o<0)});
    if(end===G.a&&(G.one||Math.abs(cost[end]+G.t*g.f-best)<1e-6)){m+=G.L*g.f;add(G.P.slice(0,g.i))}else{m+=G.L*(1-g.f);add(G.P.slice(g.i),true)}}
  add([g.p]);
  return {c,km:m/1000,min:best/60}}

async function find(a,b){
  const z=ZONES.find(([,s,w,n,e])=>[a,b].every(p=>p.lat>s&&p.lat<n&&p.lng>w&&p.lng<e));if(!z)return null;
  try{return route(await net(z[0]),a,b)}catch(e){return null}}
window.StaysWays={find};
})();
