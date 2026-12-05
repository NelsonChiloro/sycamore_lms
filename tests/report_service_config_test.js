'use strict';
const assert = require('assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const {readConfig} = require('../bulk_report/reportServiceConfig');
const file = path.join(os.tmpdir(), `report-config-${process.pid}.php`);
try {
    fs.writeFileSync(file, "const REPORT_SERVICE_BASE_URL = 'http://127.0.0.1:5678';");
    assert.strictEqual(readConfig(file).port, 5678);
    fs.writeFileSync(file, "const REPORT_SERVICE_BASE_URL = 'http://localhost';");
    assert.strictEqual(readConfig(file).port, 80);
    fs.writeFileSync(file, 'invalid');
    assert.throws(() => readConfig(file));
    console.log('PASS: shared configuration, alternate port and missing setting');
} finally { fs.unlinkSync(file); }
