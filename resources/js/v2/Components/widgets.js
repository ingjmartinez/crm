import { defineAsyncComponent } from 'vue';

export const widgetComponents = {
    UiMultiselect: defineAsyncComponent(async () => {
        await import('@vueform/multiselect/themes/default.css');
        return (await import('@vueform/multiselect')).default;
    }),
    UiSlider: defineAsyncComponent(async () => {
        await import('@vueform/slider/themes/default.css');
        return (await import('@vueform/slider')).default;
    }),
    UiToggle: defineAsyncComponent(async () => {
        await import('@vueform/toggle/themes/default.css');
        return (await import('@vueform/toggle')).default;
    }),
    UiDatePicker: defineAsyncComponent(async () => {
        await import('flatpickr/dist/flatpickr.css');
        return (await import('vue-flatpickr-component')).default;
    }),
    UiApexChart: defineAsyncComponent(() => import('vue3-apexcharts')),
    UiCalendar: defineAsyncComponent(() => import('@fullcalendar/vue3')),
    UiScrollbar: defineAsyncComponent(async () => {
        await import('simplebar-vue/dist/simplebar.min.css');
        return (await import('simplebar-vue')).default;
    }),
};
