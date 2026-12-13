/* Plan du trajet A → B façon VTC : carte OpenFreeMap (gratuite, sans clé) + tracé routier OSRM.
   MapLibre est chargé seulement quand un plan s'affiche. Sans WebGL ou sans réseau : schéma SVG net. */
(()=>{
const V=(window.SV_IMG||'')+'vendor/maplibre/';
const STYLE='https://tiles.openfreemap.org/styles/positron';
const ACC='#B4532A',INK='#2A1610';
const routes=new Map();let lib=null;
const esc=s=>String(s).replace(/[&<>"]/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[m]));
function load(){if(window.maplibregl)return Promise.resolve(window.maplibregl);
  if(lib)return lib;
  lib=new Promise((ok,ko)=>{const l=document.createElement('link');l.rel='stylesheet';l.href=V+'maplibre-gl.css';document.head.appendChild(l);
    const s=document.createElement('script');s.src=V+'maplibre-gl.js';s.onload=()=>ok(window.maplibregl);s.onerror=ko;document.head.appendChild(s)});
  return lib}
async function line(a,b){const k=[a.lat,a.lng,b.lat,b.lng].map(x=>(+x).toFixed(5)).join(',');
  if(routes.has(k))return routes.get(k);
  let c=null;
  try{const r=await fetch('https://router.project-osrm.org/route/v1/driving/'+a.lng+','+a.lat+';'+b.lng+','+b.lat+'?overview=full&geometries=geojson');
    if(r.ok){const j=await r.json();c=j.routes&&j.routes[0]&&j.routes[0].geometry.coordinates}}catch(e){}
  if(!c||c.length<2){/* courbe douce entre A et B */const n=32,mx=(a.lng+b.lng)/2,my=(a.lat+b.lat)/2,dx=b.lng-a.lng,dy=b.lat-a.lat,o=.18;
    c=[];for(let i=0;i<=n;i++){const t=i/n,cx=mx-dy*o,cy=my+dx*o;c.push([(1-t)*(1-t)*a.lng+2*(1-t)*t*cx+t*t*b.lng,(1-t)*(1-t)*a.lat+2*(1-t)*t*cy+t*t*b.lat])}}
  routes.set(k,c);return c}
const pin=(t,lab)=>{const e=document.createElement('div');e.className='rt-pin rt-'+t;e.innerHTML='<i>'+t.toUpperCase()+'</i><span>'+esc(lab)+'</span>';return e};
function webgl(){try{const c=document.createElement('canvas');return !!(c.getContext('webgl2')||c.getContext('webgl'))}catch(e){return false}}
function svg(el,a,b,c){const W=640,H=300,P=48;
  let x0=Infinity,x1=-Infinity,y0=Infinity,y1=-Infinity;const my=l=>Math.log(Math.tan(Math.PI/4+l*Math.PI/360));
  c.forEach(([x,y])=>{const Y=my(y);x0=Math.min(x0,x);x1=Math.max(x1,x);y0=Math.min(y0,Y);y1=Math.max(y1,Y)});
  const sx=(x1-x0)*Math.PI/180||1e-4,sy=(y1-y0)||1e-4,k=Math.min((W-2*P)/sx,(H-2*P)/sy),ox=(W-sx*k)/2,oy=(H-sy*k)/2;
  const pr=([x,y])=>[ox+(x-x0)*Math.PI/180*k,H-oy-(my(y)-y0)*k];
  const d=c.map((p,i)=>(i?'L':'M')+pr(p).map(v=>v.toFixed(1)).join(' ')).join('');
  const A=pr(c[0]),B=pr(c[c.length-1]);
  el.querySelector('.rt-map').innerHTML='<svg viewBox="0 0 '+W+' '+H+'" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Trajet de '+esc(a.name)+' à '+esc(b.name)+'"><defs><pattern id="rtg" width="24" height="24" patternUnits="userSpaceOnUse"><path d="M24 0H0v24" fill="none" stroke="#EFE4D6" stroke-width="1"/></pattern></defs><rect width="100%" height="100%" fill="#FBF6EF"/><rect width="100%" height="100%" fill="url(#rtg)"/>'+
    '<path d="'+d+'" fill="none" stroke="#fff" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/><path d="'+d+'" fill="none" stroke="'+ACC+'" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>'+
    '<circle cx="'+A[0]+'" cy="'+A[1]+'" r="10" fill="'+INK+'" stroke="#fff" stroke-width="3"/><rect x="'+(B[0]-10)+'" y="'+(B[1]-10)+'" width="20" height="20" rx="4" fill="'+ACC+'" stroke="#fff" stroke-width="3"/></svg>'}
async function mount(el,a,b,info){
  if(!el||!a||!b||a.lat==null||b.lat==null)return;
  el.innerHTML='<div class="rt-map"></div><div class="rt-chip"><b>'+esc(info.time)+'</b><span>'+esc(info.km)+'</span></div><div class="rt-ab"><p><i>A</i>'+esc(a.name)+'</p><p><i>B</i>'+esc(b.name)+'</p></div>';
  const c=await line(a,b);if(!el.isConnected)return;
  if(!webgl()){svg(el,a,b,c);return}
  let gl;try{gl=await load()}catch(e){svg(el,a,b,c);return}
  if(!el.isConnected)return;
  const box=el.querySelector('.rt-map');
  const bounds=c.reduce((bb,p)=>bb.extend(p),new gl.LngLatBounds(c[0],c[0]));
  let map;try{map=new gl.Map({container:box,style:STYLE,bounds,fitBoundsOptions:{padding:{top:70,bottom:44,left:40,right:40},maxZoom:15},interactive:false,attributionControl:{compact:true},fadeDuration:0})}catch(e){svg(el,a,b,c);return}
  let ok=false;const t=setTimeout(()=>{if(!ok){map.remove();svg(el,a,b,c)}},8000);
  map.on('load',()=>{ok=true;clearTimeout(t);
    map.addSource('rt',{type:'geojson',data:{type:'Feature',geometry:{type:'LineString',coordinates:c}}});
    map.addLayer({id:'rt-case',type:'line',source:'rt',layout:{'line-cap':'round','line-join':'round'},paint:{'line-color':'#fff','line-width':9}});
    map.addLayer({id:'rt-line',type:'line',source:'rt',layout:{'line-cap':'round','line-join':'round'},paint:{'line-color':ACC,'line-width':5}});
    new gl.Marker({element:pin('a',a.name),anchor:'center'}).setLngLat(c[0]).addTo(map);
    new gl.Marker({element:pin('b',b.name),anchor:'center'}).setLngLat(c[c.length-1]).addTo(map);
    el.classList.add('rt-on')});
  const fold=()=>{const a=box.querySelector('.maplibregl-ctrl-attrib');if(a)a.classList.remove('maplibregl-compact-show')};map.once('idle',fold);map.on('load',fold);
  map.on('error',()=>{if(!ok){clearTimeout(t);try{map.remove()}catch(e){}svg(el,a,b,c)}});
}
window.Route={mount};
})();
