import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';
import registerThemeSwitcher from './theme-switcher';
import initDateRangePickers from './date-range-picker';

window.Alpine = Alpine;
window.Chart = Chart;

registerThemeSwitcher(Alpine);

Alpine.start();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDateRangePickers);
} else {
    initDateRangePickers();
}

window.addEventListener('load', initDateRangePickers);
