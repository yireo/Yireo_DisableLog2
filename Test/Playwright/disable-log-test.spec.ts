import {test, LUMA_THEME} from '@yireo-disablelog2/disable-log';
import {defineDisableLogTests} from '@yireo-disablelog2/disable-log-tests';

test.describe('Disable log (Luma)', function () {
    defineDisableLogTests(LUMA_THEME);
});
