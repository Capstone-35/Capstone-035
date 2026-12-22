import './bootstrap';
import Chart from 'chart.js/auto';
import { createApp } from 'vue';
import CustomerMenuCatalog from './components/CustomerMenuCatalog.vue';
import CustomerCart from './components/CustomerCart.vue';
import CustomerCheckout from './components/CustomerCheckout.vue';
import PosManualOrder from './components/PosManualOrder.vue';
import PosOrderItemsEditor from './components/PosOrderItemsEditor.vue';
import KdsBoard from './components/KdsBoard.vue';
import ManagerDashboard from './components/ManagerDashboard.vue';
import OwnerDashboard from './components/OwnerDashboard.vue';

window.Chart = Chart;

const vueComponents = {
    CustomerMenuCatalog,
    CustomerCart,
    CustomerCheckout,
    PosManualOrder,
    PosOrderItemsEditor,
    KdsBoard,
    ManagerDashboard,
    OwnerDashboard,
};

function mountVueIslands() {
    document.querySelectorAll('[data-vue-component]').forEach((el) => {
        if (el.dataset.vueMounted === 'true') {
            return;
        }
        const name = el.dataset.vueComponent;
        const Component = vueComponents[name];
        if (!Component) {
            return;
        }

        let props = {};
        if (el.dataset.vuePropsId) {
            const scriptEl = document.getElementById(el.dataset.vuePropsId);
            if (scriptEl) {
                try {
                    props = JSON.parse(scriptEl.textContent || '{}');
                } catch (e) {
                    console.error(`Failed to parse Vue props for ${name}:`, e);
                }
            }
        }

        el.dataset.vueMounted = 'true';
        createApp(Component, props).mount(el);
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mountVueIslands);
} else {
    mountVueIslands();
}
