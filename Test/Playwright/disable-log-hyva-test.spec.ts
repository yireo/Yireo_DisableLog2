import {test, HYVA_THEME} from '@yireo-disablelog2/disable-log';
import {defineDisableLogTests} from '@yireo-disablelog2/disable-log-tests';

test.describe('Disable log (Hyva)', function () {
    defineDisableLogTests(HYVA_THEME);
});
