// CI-only: validate a CycloneDX 1.6 JSON SBOM strictly against the official
// schema bundled with @cyclonedx/cyclonedx-library (pinned in this directory's
// lockfile). Usage: node validate.cjs <sbom.json>. Exit 0 valid, 1 invalid,
// 2 the validator could not run (never a pass).
'use strict';
const fs = require('fs');
const {Validation, Spec} = require('@cyclonedx/cyclonedx-library');

const file = process.argv[2];
if (!file) {
    console.error('usage: node validate.cjs <sbom.json>');
    process.exit(2);
}
const validator = new Validation.JsonStrictValidator(Spec.Version.v1dot6);
validator.validate(fs.readFileSync(file, 'utf8')).then((errors) => {
    if (errors === null) {
        console.log(`valid CycloneDX 1.6: ${file}`);
        process.exit(0);
    }
    console.error(`INVALID CycloneDX 1.6: ${file}`);
    console.error(JSON.stringify(errors, null, 2));
    process.exit(1);
}).catch((error) => {
    console.error(`validator did not run: ${error}`);
    process.exit(2);
});
