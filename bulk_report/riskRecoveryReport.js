const moment = require('moment');
const fs = require('fs');
const path = require('path');

// Embed the export runtime in saved previews. Apache/static-route permissions
// and later file moves must not prevent an already-generated report exporting.
function excelRuntime(readFile = fs.readFileSync) {
    let library = '';
    let handler = '';
    try { library = readFile(path.join(__dirname, 'public/vendor/xlsx.full.min.js'), 'utf8'); }
    catch (error) { console.warn('Risk Recovery: local Excel library unavailable; using browser fallback:', error.code || error.message); }
    try { handler = readFile(path.join(__dirname, 'public/reportExcelExport.js'), 'utf8'); }
    catch (error) { console.warn('Risk Recovery: export handler unavailable; using embedded fallback:', error.code || error.message); }
    if (!handler) handler = `window.downloadReportExcel = function(id, filename, name) {
        var data=JSON.parse(document.getElementById(id).textContent), book=XLSX.utils.book_new();
        if(data.sheets){data.sheets.forEach(function(s){XLSX.utils.book_append_sheet(book,XLSX.utils.aoa_to_sheet(s.rows),s.name);});XLSX.writeFile(book,filename,{bookType:'xlsx'});return;}
        XLSX.utils.book_append_sheet(book,XLSX.utils.aoa_to_sheet([data.headers].concat(data.rows)),name);
        if(data.summary) XLSX.utils.book_append_sheet(book,XLSX.utils.aoa_to_sheet(data.summary),'Summary');
        XLSX.writeFile(book,filename,{bookType:'xlsx'});
    };`;
    const fallback = library ? '' : `
    (function(){
        var original=window.downloadReportExcel, loading;
        window.downloadReportExcel=async function(){
            var args=arguments;
            try {
                if(!window.XLSX){
                    if(!loading) loading=new Promise(function(resolve,reject){
                        var script=document.createElement('script');
                        script.src='https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js';
                        script.onload=function(){window.XLSX?resolve():reject(new Error('Excel library unavailable'));};
                        script.onerror=function(){reject(new Error('Excel library could not load'));};
                        document.head.appendChild(script);
                    });
                    await loading;
                }
                return original.apply(window,args);
            } catch(error){ loading=null; window.alert('Excel export could not load. Please check the report export files or network connection.'); }
        };
    }());`;
    return [library, handler, fallback].join('\n;\n').replace(/<\/script/gi, '<\\/script');
}

async function generateRiskRecoveryReport(filters, reportId, reportTrackers, db) {
    return require('./writeoffRecoveries').generateWriteoffRecoveries(filters,reportId,reportTrackers,db,excelRuntime);
}
module.exports = { generateRiskRecoveryReport, excelRuntime };
