<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppIcon from '../Components/AppIcon.vue';

const page = usePage();
const mobileOpen = ref(false);
const collapsed = ref(false);
const isMobile = ref(false);
const toggleButton = ref(null);
const initial = computed(() => page.props.auth.user.name?.charAt(0).toUpperCase() || 'U');
const active = (url) => page.url.split('?')[0].replace(/\/$/, '') === url.replace(/\/$/, '');
function closeMenu() {
    mobileOpen.value = false;
}
function toggleMenu() {
    if (window.matchMedia('(max-width: 767px)').matches) mobileOpen.value = !mobileOpen.value;
    else collapsed.value = !collapsed.value;
}
function handleEscape(event) {
    if (event.key === 'Escape' && mobileOpen.value) {
        closeMenu();
        toggleButton.value?.focus();
    }
}
function handleResize() {
    isMobile.value = window.matchMedia('(max-width: 767px)').matches;
    if (isMobile.value) collapsed.value = false;
    if (!isMobile.value) closeMenu();
}
watch(collapsed, (value) => document.documentElement.setAttribute('data-sidebar-size', value ? 'sm' : 'lg'));
watch(mobileOpen, (value) => document.body.classList.toggle('vertical-sidebar-enable', value));
watch(() => page.url, closeMenu);
onMounted(() => {
    handleResize();
    window.addEventListener('resize', handleResize);
    document.addEventListener('keydown', handleEscape);
});
onUnmounted(() => {
    window.removeEventListener('resize', handleResize);
    document.removeEventListener('keydown', handleEscape);
    document.body.classList.remove('vertical-sidebar-enable');
});
</script>

<template>
    <div id="layout-wrapper" class="v2-shell">
        <a href="#v2-content" class="v2-skip-link">Ir al contenido</a>
        <header id="page-topbar">
            <div class="layout-width"><div class="navbar-header">
                <div class="d-flex align-items-center gap-3">
                    <button ref="toggleButton" type="button" class="btn btn-icon v2-menu-toggle" :aria-expanded="mobileOpen || !collapsed" aria-controls="v2-sidebar" aria-label="Abrir o contraer menú" @click="toggleMenu"><AppIcon name="menu" /></button>
                    <span class="v2-topbar-label">Grupo Joselito <span class="v2-topbar-divider">/</span> <b>CRM</b></span>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <details class="v2-account">
                        <summary aria-label="Opciones de tu cuenta"><span class="v2-avatar">{{ initial }}</span><span class="v2-user-name">{{ page.props.auth.user.name }}<small>Superadministrador</small></span></summary>
                        <div class="v2-account-menu"><strong>{{ page.props.auth.user.name }}</strong><small>{{ page.props.auth.user.email }}</small><a :href="page.props.legacyUrl">Volver al CRM</a><form method="post" :action="page.props.logoutUrl"><input type="hidden" name="_token" :value="page.props.csrfToken"><button type="submit">Cerrar sesión</button></form></div>
                    </details>
                </div>
            </div></div>
        </header>

        <aside id="v2-sidebar" class="app-menu navbar-menu" :inert="isMobile && !mobileOpen" aria-label="Menú principal">
            <div class="navbar-brand-box"><a :href="page.props.legacyUrl" class="v2-brand" aria-label="CRM, inicio"><span class="v2-brand-symbol">J<span></span></span><span class="v2-brand-text">Joselito<span>CRM</span></span></a></div>
            <div class="v2-sidebar-scroll"><nav><ul class="navbar-nav" id="navbar-nav">
                <li class="menu-title"><span>ESPACIO DE TRABAJO</span></li>
                <li v-for="item in page.props.navigation" :key="item.url" class="nav-item"><component :is="item.inertia ? Link : 'a'" :href="item.url" class="nav-link menu-link" :class="{ active: active(item.url) }" :aria-current="active(item.url) ? 'page' : undefined" :title="item.label" @click="closeMenu"><AppIcon :name="item.icon" /><span>{{ item.label }}</span></component></li>
            </ul></nav>
            </div>
            <a class="v2-legacy-link" :href="page.props.legacyUrl" title="Volver al CRM actual"><AppIcon name="back" /><span>Volver al CRM actual</span></a>
        </aside>
        <button v-if="mobileOpen" class="vertical-overlay v2-sidebar-overlay" type="button" aria-label="Cerrar menú" @click="closeMenu"></button>

        <div class="main-content"><main id="v2-content" tabindex="-1" class="page-content"><div class="container-fluid"><slot /></div></main><footer class="footer"><div class="container-fluid d-flex justify-content-between flex-wrap gap-2"><span>© {{ new Date().getFullYear() }} Grupo Joselito</span><span>Tu operación, en un solo lugar.</span></div></footer></div>
    </div>
</template>
