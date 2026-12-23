/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @conduction/bookings-widget — npm entrypoint.
 *
 * Re-exports the script-tag embed loader for partners that import the
 * widget from their bundler (Webpack/Vite/Rollup). The Vue component
 * source lives in `./src/SelfServiceWidget.vue`, inside this package.
 */

export { BookingWidget, default } from './src/WidgetEmbed.js'
