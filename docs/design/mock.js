// Static sample data for both mock-ups. In the real UI all of this comes from backend events.
const D='src/Infrastructure/Temporal/PurchaseWorkflow.php'
const step=(name,kind,note,ms)=>({name,kind,note,ms})
const created=step('Create order','go','Done',34),reserved=step('Reserve key','go','Done',41)
const MARK={go:'✓',retry:'↻',fail:'✕',undo:'↩',wait:'…'}
const MOMENTS={
 charging:{label:'Charging',now:'The payment provider is charging the card. One key is reserved and waiting.',at:['temporal','payment',.62],kind:'go',tag:'Charge, attempt 1 of 5',done:['orders','inventory'],active:'payment',rows:[created,reserved,step('Charge card','wait','Running',620)]},
 retry:{label:'Retrying',now:'The provider did not answer in time. Nobody knows yet if the money moved, so the same request is sent again in 1.6 seconds.',at:['temporal','payment',.5],kind:'retry',tag:'Attempt 2 of 5 in 1.6 s',done:['orders','inventory'],active:'payment',rows:[created,reserved,step('Charge card','retry','Attempt 1 timed out',3004)]},
 undo:{label:'Undoing',now:'The card was declined. The refund is confirmed, and now the reserved key goes back on sale.',at:['temporal','inventory',.45],kind:'undo',tag:'Undo: release key',done:['orders'],failed:'payment',undone:['payment'],active:'inventory',rows:[created,reserved,step('Charge card','fail','Card declined',88),step('Refund','undo','Undone',52),step('Release key','undo','Running',19)]},
 open:{label:'Circuit open',now:'Three calls failed in a row, so the circuit breaker is open. The purchase waits 7.5 seconds instead of calling a provider that is down.',at:['temporal','payment',.4],kind:'retry',tag:'Waiting 7.5 s for the breaker',breaker:'open',done:['orders','inventory'],active:'payment',rows:[created,reserved,step('Charge card','fail','Attempt 3 failed',12),step('Circuit breaker','fail','Opened',0),step('Charge card','retry','Attempt 4 waits',7500)]},
 offline:{label:'Worker offline',now:'The worker is stopped. Temporal remembers every finished step, so the purchase continues when a worker returns.',at:['temporal','payment',0],kind:'wait',tag:'Progress saved, waiting for a worker',worker:false,done:['orders','inventory'],rows:[created,reserved,step('Worker','wait','Offline',0)]},
 done:{label:'Completed',now:'The buyer has the key. The order list is updated a moment later, because it is a separate copy for reading.',at:['temporal','delivery',1],kind:'go',tag:'Key delivered',lag:true,done:['orders','inventory','payment','delivery'],rows:[created,reserved,step('Charge card','go','Done',96),step('Deliver key','go','Done',38),step('Order list updated','go','8 ms later',8)]}}
const NAMES={buyer:'Buyer',api:'API',temporal:'Temporal',orders:'Orders',inventory:'Inventory',payment:'Payment',delivery:'Delivery',read:'Order list'}
const ICON={buyer:'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM4 21c0-5 3-7 8-7s8 2 8 7',api:'M8 6 2 12l6 6M16 6l6 6-6 6',temporal:'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18ZM12 7v5l4 2',orders:'M6 3h12v18l-3-2-3 2-3-2-3 2ZM9 8h6M9 12h6',inventory:'M8 15a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM12 11h9v4M17 11v3',payment:'M3 6h18v12H3ZM3 10h18M6 15h4',delivery:'M4 12v8h16v-8M12 3v12M8 11l4 4 4-4',read:'M4 5h16M4 10h16M4 15h16M4 20h10'}
const icon=(n,x,y,s=1)=>`<path d="${ICON[n]}" transform="translate(${x-12*s} ${y-12*s}) scale(${s})" fill="none" stroke="currentColor" stroke-width="${1.7/s}" stroke-linecap="round" stroke-linejoin="round"/>`
// Colour is never the only signal: each kind of token also has its own shape.
const token=(x,y,kind)=>{const c=`var(--${kind==='wait'?'dim':kind})`
 return `<circle cx="${x}" cy="${y}" r="30" fill="url(#glow-${kind})"/>`+(kind==='undo'?`<path d="M${x-13} ${y}l19-11v22Z" fill="${c}"/>`:kind==='retry'?`<circle cx="${x}" cy="${y}" r="16" fill="none" stroke="${c}" stroke-width="3" stroke-dasharray="66 101" transform="rotate(-90 ${x} ${y})"/><circle cx="${x}" cy="${y}" r="8" fill="${c}"/>`:kind==='wait'?`<path d="M${x-7} ${y-9}v18M${x+7} ${y-9}v18" stroke="var(--ink)" stroke-width="6"/>`:`<circle cx="${x}" cy="${y}" r="10" fill="${c}"/>`)}
const defs=`<defs>${['go','retry','fail','undo','wait'].map(k=>`<radialGradient id="glow-${k}"><stop offset="0" stop-color="var(--${k==='wait'?'dim':k})" stop-opacity=".55"/><stop offset="1" stop-color="var(--${k==='wait'?'dim':k})" stop-opacity="0"/></radialGradient>`).join('')}</defs>`
const pill=(x,y,t,kind,w=t.length*7.4+26)=>`<rect x="${x-w/2}" y="${y-15}" width="${w}" height="30" rx="6" fill="var(--bg)" stroke="var(--${kind==='wait'?'dim':kind})"/><text x="${x}" y="${y+5}" style="font-size:14px">${t}</text>`
const ms=v=>v?v>=1000?(v/1000).toFixed(1)+' s':v+' ms':''
const $=id=>document.getElementById(id)
const SCENARIOS=['Success','Card declined','Provider down','Slow provider','Charged, but timed out']
const CHOSEN={undo:1,open:2,retry:4}
const EXTRA=`<button>Send same request twice</button><button>10 buyers, 1 key</button>`
const SPEED=`<span>Playback</span><button aria-pressed="true">1x</button><button>0.5x</button><button>0.25x</button>`
function start(render){
 let key=MOMENTS[location.hash.slice(1)]?location.hash.slice(1):'undo'
 $('extra').innerHTML=EXTRA;$('speed').innerHTML=SPEED
 const draw=()=>{const m=MOMENTS[key]
  $('moments').innerHTML='<span>Mock-up, sample data. Show the moment:</span>'+Object.entries(MOMENTS).map(([k,v])=>`<button data-k="${k}" aria-pressed="${k===key}">${v.label}</button>`).join('')
  $('now').textContent=m.now
  $('controls').innerHTML=SCENARIOS.map((t,i)=>`<button aria-pressed="${i===(CHOSEN[key]||0)}">${t}</button>`).join('')
  $('offline').innerHTML=m.worker===false?'<p class="off">Bring it back: <code>docker compose start worker</code></p>':'Try a crash: <code>docker compose stop worker</code>'
  render(m,innerWidth<760)}
 $('moments').onclick=e=>{const k=e.target.dataset.k;if(k){key=k;history.replaceState(null,'','#'+k);draw()}}
 addEventListener('resize',draw);draw()}
