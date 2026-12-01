import { defineAsyncComponent } from 'vue';

const bootstrapComponent = (name) => defineAsyncComponent(async () => {
    const library = await import('bootstrap-vue-next');
    if (!library[name]) throw new Error(`Componente Bootstrap Vue desconocido: ${name}`);
    return library[name];
});

export const uiComponents = {
    UiButton: bootstrapComponent('BButton'),
    UiCard: bootstrapComponent('BCard'),
    UiModal: bootstrapComponent('BModal'),
    UiTable: bootstrapComponent('BTable'),
    UiPagination: bootstrapComponent('BPagination'),
    UiInput: bootstrapComponent('BFormInput'),
    UiTextarea: bootstrapComponent('BFormTextarea'),
    UiSelect: bootstrapComponent('BFormSelect'),
    UiCheckbox: bootstrapComponent('BFormCheckbox'),
    UiFormGroup: bootstrapComponent('BFormGroup'),
    UiInputGroup: bootstrapComponent('BInputGroup'),
    UiAlert: bootstrapComponent('BAlert'),
    UiBadge: bootstrapComponent('BBadge'),
    UiDropdown: bootstrapComponent('BDropdown'),
    UiDropdownItem: bootstrapComponent('BDropdownItem'),
    UiTabs: bootstrapComponent('BTabs'),
    UiTab: bootstrapComponent('BTab'),
    UiAccordion: bootstrapComponent('BAccordion'),
    UiAccordionItem: bootstrapComponent('BAccordionItem'),
    UiSpinner: bootstrapComponent('BSpinner'),
    UiProgress: bootstrapComponent('BProgress'),
    UiCollapse: bootstrapComponent('BCollapse'),
};
