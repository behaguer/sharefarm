import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';
import { copyFileSync, mkdirSync, existsSync, readdirSync, statSync } from 'fs';
import { resolve, join } from 'path';

export default defineConfig({
    server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        watch: {
            usePolling: true,
            interval: 100,
        },
        cors: {
            origin: 'http://localhost',
            credentials: true,
        },
        hmr: {
            host: 'localhost',
        },
        origin: 'http://localhost:5173',
    },
    plugins: [
        laravel({
            input: ['resources/js/app.ts'],
            ssr: 'resources/js/ssr.ts',
            refresh: true,
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        {
            name: 'copy-assets',
            buildStart() {
                const copyDirectory = (src: string, dest: string) => {
                    if (!existsSync(dest)) {
                        mkdirSync(dest, { recursive: true });
                    }
                    
                    const entries = readdirSync(src, { withFileTypes: true });
                    
                    for (const entry of entries) {
                        const srcPath = join(src, entry.name);
                        const destPath = join(dest, entry.name);
                        
                        if (entry.isDirectory()) {
                            copyDirectory(srcPath, destPath);
                        } else {
                            copyFileSync(srcPath, destPath);
                        }
                    }
                };
                
                // Copy entire resources/img directory to public/img
                const sourceDir = resolve(__dirname, 'resources/img');
                const destDir = resolve(__dirname, 'public/img');
                
                try {
                    if (existsSync(sourceDir)) {
                        copyDirectory(sourceDir, destDir);
                        console.log('✓ Copied resources/img/ to public/img/');
                    }
                } catch (error) {
                    console.warn('⚠ Could not copy img directory:', error);
                }
            }
        }
    ],
});
