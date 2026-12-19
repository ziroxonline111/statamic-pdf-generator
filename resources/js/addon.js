import Overview from './pages/Overview.vue';

Statamic.booting(() => {
    Statamic.$inertia.register('statamic-pdf-generator::Overview', Overview);
});
