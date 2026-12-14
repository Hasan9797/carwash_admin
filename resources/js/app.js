import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';
import registerThemeSwitcher from './theme-switcher';
import initDateRangePickers from './date-range-picker';
import registerPlateInputs from './plate-input';

window.Alpine = Alpine;
window.Chart = Chart;

registerThemeSwitcher(Alpine);
registerPlateInputs();

Alpine.start();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDateRangePickers);
} else {
    initDateRangePickers();
}

window.addEventListener('load', initDateRangePickers);
