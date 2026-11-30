import {test, LUMA_THEME} from './lib/email-tester';
import {defineEmailTesterTests} from './lib/email-tester-tests';

test.use({trace: 'off', video: 'off', screenshot: 'off'});

test.describe('EmailTester (Luma)', function () {
    defineEmailTesterTests(LUMA_THEME);
});
