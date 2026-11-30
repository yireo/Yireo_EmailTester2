import {test, HYVA_THEME} from './lib/email-tester';
import {defineEmailTesterTests} from './lib/email-tester-tests';

test.use({trace: 'off', video: 'off', screenshot: 'off'});

test.describe('EmailTester (Hyva)', function () {
    defineEmailTesterTests(HYVA_THEME);
});
