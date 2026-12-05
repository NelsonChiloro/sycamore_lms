'use strict';
const fs = require('fs');
const path = require('path');
// Keep the endpoint literal in the PHP helper as the single deployment setting.
function readConfig(file = path.join(__dirname, '../application/helpers/report_service_helper.php')) {
    const source = fs.readFileSync(file, 'utf8');
    const match = source.match(/^const REPORT_SERVICE_BASE_URL = '([^']+)';/m);
    if (!match) throw new Error('REPORT_SERVICE_BASE_URL is missing from report_service_helper.php');
    const url = new URL(match[1]);
    if (!['http:', 'https:'].includes(url.protocol)) throw new Error('Report service requires an HTTP(S) URL');
    const port = Number(url.port || (url.protocol === 'https:' ? 443 : 80));
    return { baseUrl: match[1].replace(/\/$/, ''), port };
}
module.exports = { ...readConfig(), readConfig };
