let carga;

export function cargarApexCharts(url) {
    if (window.ApexCharts) return Promise.resolve(window.ApexCharts);
    if (!carga) {
        carga = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = url;
            script.async = true;
            const fallar = () => {
                carga = null;
                script.remove();
                reject(new Error('No se pudo cargar el gráfico de ventas.'));
            };
            script.onload = () => window.ApexCharts ? resolve(window.ApexCharts) : fallar();
            script.onerror = fallar;
            document.head.appendChild(script);
        });
    }
    return carga;
}
