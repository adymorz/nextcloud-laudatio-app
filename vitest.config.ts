/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vitest/config'

// Unit tests of the frontend, `npm test`. The build uses vite.config.ts.
export default defineConfig({
	plugins: [vue()],
	test: {
		environment: 'happy-dom',
		include: ['src/**/*.spec.ts'],
		server: {
			deps: {
				// Its components import their CSS, which Node can't load
				inline: [/@nextcloud\/vue/],
			},
		},
	},
})
