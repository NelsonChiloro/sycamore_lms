'use strict';
const {MODES,normalizeFilters,generateExposureClassificationReport} = require('./exposureClassificationReport');

function registerExposureClassificationRoute(app,dependencies) {
    const {query,db,fs,moment,getReportPaths,reportTrackers,resolveSupervisor}=dependencies;
    app.post('/generate-report-exposure-classification',async(req,res)=>{
        let id=null,timer=null;
        try {
            let filters;
            try { filters=normalizeFilters(req.body); }
            catch(error){res.status(400).json({error:error.message});return;}
            const asOf=moment().utcOffset(120).format('YYYY-MM-DD');
            const inserted=await query('INSERT INTO reports SET ?',[{report_type:filters.mode,
                user:String(req.body.user||'System').slice(0,200),user_id:Number(req.body.user_id)||0,
                status:'in progress',percentage:5,report_date_to:asOf}]);
            id=inserted.insertId;
            res.status(202).json({message:`${MODES[filters.mode].title} is being generated.`,report_id:id});
            reportTrackers[id]={percentage:5};
            timer=setInterval(()=>query('UPDATE reports SET percentage=? WHERE id=?',[reportTrackers[id]?.percentage||5,id])
                .catch(error=>console.error('Classification progress update failed:',error)),5000);
            const html=await generateExposureClassificationReport(filters,id,reportTrackers,db,resolveSupervisor);
            const paths=getReportPaths(filters.mode,`${moment().format('YYYYMMDD_HHmmss')}_${id}`);
            await fs.promises.writeFile(paths.filePath,html);
            clearInterval(timer);timer=null;
            await query('UPDATE reports SET ? WHERE id=?',[{status:'completed',percentage:100,download_link:paths.dbPath,completed_time:new Date()},id]);
        } catch(error) {
            console.error('Exposure classification generation failed:',error);
            if(timer){clearInterval(timer);timer=null;}
            if(id!==null) {
                try {await query('UPDATE reports SET ? WHERE id=?',[{status:'failed',error_message:error.message,completed_time:new Date()},id]);}
                catch(updateError){await query('UPDATE reports SET completed_time=?,percentage=0 WHERE id=?',[new Date(),id]).catch(e=>console.error('Classification failure status could not be saved:',e));}
            } else if(!res.headersSent) res.status(500).json({error:'Classification report could not be queued.'});
        } finally {if(timer)clearInterval(timer);if(id!==null)delete reportTrackers[id];}
    });
}
module.exports={registerExposureClassificationRoute};
