import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    build: {
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (!id.includes('node_modules')) return;
                    if (id.includes('@tensorflow/')) return 'tensorflow';
                    if (id.includes('@vladmandic/face-api')) return 'face-recognition';
                    if (id.includes('onnxruntime')) return 'onnx-runtime';
                    if (id.includes('@zxing/') || id.includes('bwip-js')) return 'barcode';
                },
            },
        },
    },
    optimizeDeps: {
        exclude: ['onnxruntime-web'],
    },
    plugins: [
        laravel({
            input: ['resources/js/semester-attendance-details.js', 'resources/js/camera-sharing.js', 'resources/css/privacy-consent.css', 'resources/js/privacy-consent.js', 'resources/js/activity-admin.js', 'resources/css/activity.css', 'resources/js/activity.js', 'resources/css/destructive-actions.css', 'resources/js/destructive-actions.js', 'resources/css/password-fields.css', 'resources/js/password-fields.js', 'resources/css/admin-reports.css', 'resources/js/admin-live-monitor.js', 'resources/js/hybrid-cloud-monitor.js', 'resources/css/themes.css', 'resources/css/portal-density.css', 'resources/css/app.css', 'resources/css/design-system.css', 'resources/css/instructor-portal.css', 'resources/css/student-portal.css', 'resources/js/app.js', 'resources/js/auto-search.js', 'resources/js/facial-enrollment.js', 'resources/js/facial-verification.js', 'resources/js/attendance-multifactor.js', 'resources/js/occupancy-monitor.js', 'resources/js/live-monitoring-station.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
