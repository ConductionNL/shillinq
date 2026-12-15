<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!--
  CashflowChartWidget — realized monthly in/out columns + net line
  from posted GL lines on liquid-asset accounts, with the 13-week
  CashflowWeek forecast appended as dimmed projection columns.

  @spec openspec/specs/financial-dashboard-graphs/spec.md
-->
<template>
	<!--
		`v-show`, NOT `v-if`, on the chart. `loading` is the module-singleton ref
		from useFinancialData(), so EVERY financial widget on the Dashboard flips
		together on each refetch (mount, then again when the persisted dateRange
		is restored). With `v-if` that unmounted the ApexCharts host mid-flight:
		vue3-apexcharts@1.8.0's init() captures `$el` in onMounted, `await`s a
		nextTick and only then constructs the chart — if the host is detached
		inside that awaited tick, onBeforeUnmount no-ops (its chart ref is still
		null), the orphaned init() resumes against a detached node and
		`render()` rejects with `Error: Element not found`, unhandled, onto
		`pageerror`. That is the uncaught error the root-page spec-coverage test
		reports on `/`. Keeping the host mounted closes the window.
	-->
	<div class="cashflow-chart" data-testid="cashflow-chart">
		<NcLoadingIcon v-if="loading" :size="32" class="cashflow-chart__loading" />
		<CnChartWidget
			v-show="!loading"
			type="line"
			:series="series"
			:categories="categories"
			height="100%"
			:options="options" />
	</div>
</template>

<script>
import { CnChartWidget } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcLoadingIcon } from '@nextcloud/vue'
import chartWidgetMixin from './chartWidgetMixin.js'
import { forecastByMonth, formatEur, monthLabel } from './financialSeries.js'

/**
 * A column series.
 *
 * @param {string} name The series name.
 * @param {Array<number|null>} data The values.
 * @return {object} The series.
 */
function columnSeries(name, data) {
	return { name, type: 'column', data }
}

/**
 * The values followed by empty points.
 *
 * @param {Array<number|null>} data The values.
 * @param {number} count How many empty points follow.
 * @return {Array<number|null>} The padded values.
 */
function padTail(data, count) {
	return [...data, ...Array(count).fill(null)]
}

/**
 * Empty points followed by the values.
 *
 * @param {number} count How many empty points come first.
 * @param {Array<number|null>} data The values.
 * @return {Array<number|null>} The padded values.
 */
function padHead(count, data) {
	return [...Array(count).fill(null), ...data]
}

/**
 * The forecast column series, padded past the realised months.
 *
 * @param {object} forecast The forecast with its cashIn and cashOut.
 * @param {number} realizedCount How many realised months come first.
 * @return {object[]} The money-in and money-out forecast series.
 */
function forecastSeries(forecast, realizedCount) {
	return [
		columnSeries(
			t('shillinq', 'Forecast in'),
			padHead(realizedCount, forecast.cashIn),
		),
		columnSeries(
			t('shillinq', 'Forecast out'),
			padHead(realizedCount, forecast.cashOut),
		),
	]
}

export default {
	name: 'CashflowChartWidget',

	components: { NcLoadingIcon, CnChartWidget },

	mixins: [chartWidgetMixin],

	computed: {
		forecast() {
			if (!this.financialData)
				return { months: [], cashIn: [], cashOut: [], cashNet: [] }
			const lastRealized = this.months[this.months.length - 1]
			return forecastByMonth(this.financialData.cashflowWeeks, lastRealized)
		},

		categories() {
			return [...this.monthLabels, ...this.forecast.months.map(monthLabel)]
		},

		series() {
			if (!this.glSeries) return []
			const forecastCount = this.forecast.months.length
			const series = [
				columnSeries(
					t('shillinq', 'Money in'),
					padTail(this.glSeries.cashIn, forecastCount),
				),
				columnSeries(
					t('shillinq', 'Money out'),
					padTail(this.glSeries.cashOut, forecastCount),
				),
				{
					name: t('shillinq', 'Net'),
					type: 'line',
					data: [...this.glSeries.cashNet, ...this.forecast.cashNet],
				},
			]
			if (forecastCount > 0) {
				series.splice(
					2,
					0,
					...forecastSeries(this.forecast, this.months.length),
				)
			}
			return series
		},

		options() {
			const colors = ['#46ba61', '#e04224']
			if (this.forecast.months.length > 0)
				colors.push('#46ba6155', '#e0422455')
			colors.push('var(--color-primary-element, #0082c9)')
			return {
				colors,
				stroke: {
					width: this.series.map((s) => (s.type === 'line' ? 3 : 0)),
				},

				plotOptions: { bar: { columnWidth: '60%', borderRadius: 2 } },
				yaxis: { labels: { formatter: (value) => formatEur(value) } },
				tooltip: {
					y: {
						formatter: (value) =>
							value === null ? '—' : formatEur(value, 2),
					},
				},
			}
		},
	},
}
</script>

<style scoped>
/*
 * The chart is drawn at height 100%, which resolves against this box: without
 * a height of its own the box was as tall as the legend (24px) and the chart
 * drew nothing visible in its dashboard cell.
 */
.cashflow-chart {
	height: 100%;
}

.cashflow-chart__loading {
	margin: 24px auto;
}
</style>
