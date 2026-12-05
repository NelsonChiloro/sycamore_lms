'use strict';
const assert=require('node:assert/strict');
const moment=require('../bulk_report/node_modules/moment');
const {registerExposureClassificationRoute}=require('../bulk_report/exposureClassificationJob');
async function run(mode,fail=false,legacy=false){
    let handler;const row={};let written='';const trackers={};let insertCount=0;
    registerExposureClassificationRoute({post(path,fn){handler=fn;}},{moment,fs:{promises:{async writeFile(path,html){written=html;}}},reportTrackers:trackers,
        getReportPaths:()=>({filePath:'test',dbPath:'reports/test.html'}),resolveSupervisor:async()=>[],
        db:{query(options,params,callback){assert.equal(options.timeout,120000);callback(fail?new Error('Fixture failure'):null,[]);}},
        query:async(sql,params)=>{
            if(sql.startsWith('INSERT')){insertCount++;Object.assign(row,params[0]);return {insertId:15};}
            if(sql.includes('SET completed_time')){row.completed_time=params[0];return {};}
            if(typeof params[0]==='object') {
                if(legacy && params[0].status==='failed')throw new Error('Legacy schema');
                Object.assign(row,params[0]);
            }
            return {};
        }});
    const response={headersSent:false,status(code){this.code=code;return this;},json(){this.headersSent=true;}};
    await handler({body:{mode}},response);
    assert.equal(Object.keys(trackers).length,0);
    if(mode==='invalid'){assert.equal(response.code,400);assert.equal(insertCount,0);return;}
    assert.equal(response.code,202);
    if(fail){assert.ok(row.completed_time);assert.equal(row.status,legacy?'in progress':'failed');}
    else {assert.equal(row.status,'completed');assert.equal(row.percentage,100);assert.ok(written.includes('Classification Summary'));}
}
(async()=>{
    const source=require('fs').readFileSync(require.resolve('../bulk_report/index.js'),'utf8');
    assert.ok(source.indexOf('app.use(express.json())')<source.indexOf('registerExposureClassificationRoute(app,'),'JSON middleware must precede the route');
    await run('RBM_ASSET_CLASSIFICATION');await run('IFRS9_STAGE3_CLASSIFICATION');await run('invalid');
    const log=console.error;console.error=()=>{};
    try{await run('RBM_ASSET_CLASSIFICATION',true);await run('IFRS9_STAGE3_CLASSIFICATION',true,true);}finally{console.error=log;}
    console.log('PASS: both new report jobs, invalid-request rejection, modern/legacy failures and timer cleanup.');
})().catch(error=>{console.error(error);process.exitCode=1;});
