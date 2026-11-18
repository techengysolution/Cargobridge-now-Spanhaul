import fs from 'node:fs';import assert from 'node:assert/strict';
const source=fs.readFileSync(process.argv[2] || 'resources/js/Pages/Consolidations/Show.jsx','utf8');const match=source.match(/const submitToShipment = event => \{([\s\S]*?)\n    \};/);assert(match);
for (const [agrees,confirmed,expected] of [[true,true,1],[false,false,0],[false,true,1]]){
 let submit=0,transform=x=>x,opts,payload,prevented=false;
 const shipmentForm={transform(fn){assert.equal(typeof fn,'function');transform=fn;return undefined},post(url,options){submit++;assert.equal(url,'consolidations.shipment.attach/4');payload=transform({shipment_batch_id:7});opts=options}};
 const f=new Function('shipmentForm','chosenShipment','route','consolidation','window','tu',`return event=>{${match[1]}}`)(shipmentForm,{agrees,shipping_method:'air',against_sentence:'Check method'},(n,id)=>`${n}/${id}`,{id:4},{confirm:()=>confirmed},s=>s);
 f({preventDefault(){prevented=true}});assert(prevented);assert.equal(submit,expected);
 if(submit){assert.equal(payload.shipment_batch_id,7);assert.equal(Boolean(payload.insist),!agrees);assert.equal(opts.preserveScroll,true);opts.onFinish();assert.deepEqual(transform({shipment_batch_id:7}),{shipment_batch_id:7})}
}
console.log('PASS: normal submission, cancelled mismatch, accepted mismatch, identity-transform reset; no network or data writes.');
