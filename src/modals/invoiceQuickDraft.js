// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Pure computation + persistence helpers for InvoiceQuickDraftModal
// (shillinq-invoice-quick-draft). Everything here is side-effect free
// except the localStorage helpers, which guard against a missing or
// throwing localStorage so the modal works in any environment. Kept out
// of the .vue file so it is independently unit-testable.

const PREFS_KEY_PREFIX = 'shillinq:invoice-quick-draft:'
const PREFS_TTL_MS = 90 * 24 * 60 * 60 * 1000 // 90 days (REQ-IQD-004)

/**
 * A fresh, empty draft line. quantity defaults to 1, VAT to the Dutch
 * high rate (21%).
 *
 * @spec openspec/changes/archive/2026-06-14-shillinq-invoice-quick-draft/proposal.md
 * @return {object} A new line object.
 */
export function defaultDraftLine() {
	return {
		description: '',
		quantity: 1,
		unitPrice: 0,
		vatRate: 21,
	}
}

/**
 * Round a number to 2 decimals (currency cents), avoiding binary
 * floating-point drift.
 *
 * @param {number} value Raw value.
 * @return {number} Rounded to 2 decimals.
 */
function round2(value) {
	return Math.round((Number(value) + Number.EPSILON) * 100) / 100
}

/**
 * Compute net, VAT and gross totals from the line items. Each line's
 * net is quantity * unitPrice; VAT applies its vatRate percentage.
 *
 * @spec openspec/changes/archive/2026-06-14-shillinq-invoice-quick-draft/proposal.md
 * @param {Array<object>} lines The draft lines.
 * @return {{net: number, vat: number, gross: number}} The totals.
 */
export function computeTotals(lines) {
	let net = 0
	let vat = 0
	for (const line of lines || []) {
		const qty = Number(line.quantity) || 0
		const price = Number(line.unitPrice) || 0
		const lineNet = qty * price
		const rate = Number(line.vatRate) || 0
		net += lineNet
		vat += lineNet * (rate / 100)
	}
	net = round2(net)
	vat = round2(vat)
	return { net, vat, gross: round2(net + vat) }
}

/**
 * Days an invoice is due after its date when the customer carries no term:
 * the product default of the server (lib/Service/PaymentTerm.php), which an
 * administrator can change with the default_payment_term_days setting.
 *
 * @type {number}
 */
export const DEFAULT_PAYMENT_TERM_DAYS = 30

/**
 * Parse a payment-terms string (`net14` / `net 30` / `30` / ...) into a
 * day count. Falls back to the default term when nothing parseable is found.
 *
 * @param {string} terms The payment-terms string.
 * @return {number} Net days.
 */
export function paymentTermDays(terms) {
	const match = String(terms || '').match(/(\d+)/)
	return match ? parseInt(match[1], 10) : DEFAULT_PAYMENT_TERM_DAYS
}

/**
 * The payment terms of a customer as a terms string: its `paymentTermDays`
 * (0 to 365) when set, else the default term (sales-invoice-sending REQ-SIS-005).
 *
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md#requirement-a-customer-carries-a-payment-term-and-a-delivery-method-req-sis-005
 * @param {object|null|undefined} customer The CustomerMaster record.
 * @return {string} The terms, e.g. `net14`.
 */
export function customerTerms(customer) {
	const days = Number(customer?.paymentTermDays)
	if (
		customer?.paymentTermDays === null
		|| customer?.paymentTermDays === undefined
		|| customer?.paymentTermDays === ''
	) {
		return `net${DEFAULT_PAYMENT_TERM_DAYS}`
	}
	return Number.isInteger(days) && days >= 0 && days <= 365
		? `net${days}`
		: `net${DEFAULT_PAYMENT_TERM_DAYS}`
}

/**
 * Compute a due date string (YYYY-MM-DD) from an invoice date plus the
 * customer's payment terms.
 *
 * @spec openspec/changes/archive/2026-06-14-shillinq-invoice-quick-draft/proposal.md
 * @param {string} invoiceDate ISO date (YYYY-MM-DD).
 * @param {string} terms Payment terms (e.g. `net30`).
 * @return {string} The due date, or '' when invoiceDate is invalid.
 */
export function dueDateFromTerms(invoiceDate, terms) {
	if (!invoiceDate) return ''
	// Parse as a UTC calendar date so the day-arithmetic below is free of
	// local-timezone DST/offset drift (toISOString() reads UTC fields).
	const m = String(invoiceDate).match(/^(\d{4})-(\d{2})-(\d{2})/)
	if (!m) return ''
	const base = new Date(Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3])))
	if (Number.isNaN(base.getTime())) return ''
	base.setUTCDate(base.getUTCDate() + paymentTermDays(terms))
	return base.toISOString().slice(0, 10)
}

/**
 * Build the quick-draft request for the server. The server checks the
 * customer, totals the lines, numbers the draft and stamps its
 * administration and lifecycle state, so none of those are sent.
 *
 * @spec openspec/specs/shillinq-invoice-quick-draft/spec.md
 * @param {object} input The collected form values.
 * @param {string} input.customerId Selected customer id.
 * @param {string} input.invoiceDate Invoice date.
 * @param {string} input.dueDate Due date.
 * @param {string} input.reference Optional reference / PO number.
 * @param {string} input.glAccount Default GL account for the lines.
 * @param {Array<object>} input.lines Draft lines.
 * @return {object} The request body.
 */
export function buildQuickDraftRequest(input) {
	const lines = (input.lines || [])
		.filter(
			(l) =>
				(l.description || '').trim().length > 0 || Number(l.unitPrice) > 0,
		)
		.map((l) => ({
			description: (l.description || '').trim(),
			quantity: Number(l.quantity) || 0,
			unitPrice: Number(l.unitPrice) || 0,
			vatRate: Number(l.vatRate) || 0,
			...(l.glAccount ? { glAccount: String(l.glAccount) } : {}),
			...(l.productId ? { productId: String(l.productId) } : {}),
			...(l.sellersItemId ? { sellersItemId: String(l.sellersItemId) } : {}),
		}))
	return {
		customerId: String(input.customerId),
		invoiceDate: input.invoiceDate,
		dueDate: input.dueDate || '',
		reference: input.reference || '',
		glAccount: input.glAccount || '',
		lines,
	}
}

/**
 * localStorage key for a given customer's quick-draft preferences.
 *
 * @param {string} customerId Customer id.
 * @return {string} The namespaced key.
 */
function prefsKey(customerId) {
	return `${PREFS_KEY_PREFIX}${customerId}`
}

/**
 * Load the last-used quick-draft preferences for a customer. Returns
 * null when absent, expired (>90 days) or unreadable.
 *
 * @spec openspec/changes/archive/2026-06-14-shillinq-invoice-quick-draft/proposal.md
 * @param {string} customerId Customer id.
 * @return {object|null} The stored prefs, or null.
 */
export function loadQuickDraftPrefs(customerId) {
	if (!customerId) return null
	try {
		const prefs = readStoredPrefs(customerId)
		if (prefs && isExpired(prefs)) {
			globalThis.localStorage?.removeItem(prefsKey(customerId))
			return null
		}
		return prefs
	} catch (e) {
		return null
	}
}

/**
 * The stored preferences object of a customer, or null when absent or not an object.
 *
 * @param {string} customerId Customer id.
 * @return {object|null}
 */
function readStoredPrefs(customerId) {
	const raw = globalThis.localStorage?.getItem(prefsKey(customerId))
	if (!raw) return null
	const parsed = JSON.parse(raw)
	return parsed && typeof parsed === 'object' ? parsed : null
}

/**
 * Whether stored preferences are older than their time to live.
 *
 * @param {object} prefs The stored preferences.
 * @return {boolean}
 */
function isExpired(prefs) {
	return Boolean(prefs.savedAt) && Date.now() - prefs.savedAt > PREFS_TTL_MS
}

/**
 * Persist the last-used quick-draft preferences for a customer.
 *
 * @spec openspec/changes/archive/2026-06-14-shillinq-invoice-quick-draft/proposal.md
 * @param {string} customerId Customer id.
 * @param {object} prefs The preferences (glAccount, vatCode, description, unitPrice).
 * @return {void}
 */
export function saveQuickDraftPrefs(customerId, prefs) {
	if (!customerId) return
	try {
		globalThis.localStorage?.setItem(
			prefsKey(customerId),
			JSON.stringify({ ...prefs, savedAt: Date.now() }),
		)
	} catch (e) {
		// Non-fatal: preferences are a convenience, not a requirement.
	}
}

/**
 * Apply a customer's stored preferences to a draft form: the GL account,
 * then the first line's blank description and price and its VAT rate.
 *
 * @param {object} form The draft form; changed in place.
 * @param {object|null} prefs The stored preferences, or null.
 */
export function applyQuickDraftPrefs(form, prefs) {
	if (!prefs) return
	if (prefs.glAccount) form.glAccount = String(prefs.glAccount)
	const line = form.lines[0]
	if (line) applyLinePrefs(line, prefs)
}

/**
 * Fill a line's blank description and price from the preferences, then set
 * its VAT rate when one is stored.
 *
 * @param {object} line The draft line; changed in place.
 * @param {object} prefs The stored preferences.
 */
function applyLinePrefs(line, prefs) {
	fillBlankLineFields(line, prefs)
	if (prefs.vatCode !== undefined && prefs.vatCode !== null)
		line.vatRate = prefs.vatCode
}

/**
 * Fill a line's blank description and price from the preferences.
 *
 * @param {object} line The draft line; changed in place.
 * @param {object} prefs The stored preferences.
 */
function fillBlankLineFields(line, prefs) {
	for (const field of ['description', 'unitPrice']) {
		if (prefs[field] && !line[field]) line[field] = prefs[field]
	}
}

/**
 * The customer option a quick draft starts with: the one whose customer is
 * the record `ref` names, by its object id, its `@self` id or its customer
 * number. Null when `ref` is empty or names no listed customer, so the
 * dialog then starts without a customer as it does elsewhere.
 *
 * @param {Array<{value: string, customer: object}>} options The customer options of the dialog.
 * @param {string} ref The starting customer: an object id or a customer number.
 * @return {object|null} The matching option, or null.
 *
 * @spec openspec/changes/archive/2026-11-25-sales-quick-draft-from-any-page/specs/shillinq-invoice-quick-draft/spec.md#requirement-the-quick-draft-opens-from-every-page-of-the-app-req-iqd-009
 */
export function startingCustomerOption(options, ref) {
	const wanted = String(ref ?? '').trim()
	if (wanted === '' || !Array.isArray(options)) {
		return null
	}
	return (
		options.find((option) => {
			const customer = option?.customer || {}
			return [
				customer.id,
				customer['@self']?.id,
				customer.uuid,
				option?.value,
			].some(
				(candidate) =>
					candidate !== undefined
					&& candidate !== null
					&& String(candidate) === wanted,
			)
		}) || null
	)
}

/** The VAT rates a quick-draft line offers. */
const LINE_VAT_RATES = [21, 9, 0]

/**
 * The product options a line offers, from the catalogue envelope of
 * `GET /api/inventory/products` (pipelinq's product master, read only).
 * A product without an id or a name is left out; the code shows beside it.
 *
 * @spec openspec/changes/archive/2026-11-30-invoice-line-product-variant/specs/shillinq-invoice-quick-draft/spec.md#requirement-req-iqd-010-a-quick-draft-line-can-be-picked-from-the-product-master-with-its-variant
 * @param {object|null|undefined} envelope The catalogue response.
 * @return {Array<{value: string, display: string, product: object}>} The options.
 */
export function productOptions(envelope) {
	const products = Array.isArray(envelope?.products) ? envelope.products : []
	return products
		.filter((product) => product && product.productId && product.name)
		.map((product) => ({
			value: String(product.productId),
			display: product.sku
				? `${product.name} (${product.sku})`
				: String(product.name),
			product,
		}))
}

/**
 * The variant options of a product: each listed variant by its name, its code
 * as the value.
 *
 * @spec openspec/changes/archive/2026-11-30-invoice-line-product-variant/specs/shillinq-invoice-quick-draft/spec.md#requirement-req-iqd-010-a-quick-draft-line-can-be-picked-from-the-product-master-with-its-variant
 * @param {object|null|undefined} product A catalogue product.
 * @return {Array<{value: string, display: string, variant: object}>} The options; empty without variants.
 */
export function variantOptions(product) {
	const variants = Array.isArray(product?.variants) ? product.variants : []
	return variants
		.filter((variant) => variant && variant.sku)
		.map((variant) => ({
			value: String(variant.sku),
			display: String(variant.name || variant.sku),
			variant,
		}))
}

/**
 * Whether a value is set (not null and not undefined).
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isSet(value) {
	return value !== null && value !== undefined
}

/**
 * Fill a line from a picked product: its name, price, VAT rate (when it is
 * one the line offers) and code, and forget an earlier variant. Picking no
 * product unlinks the line and keeps what was typed.
 *
 * @spec openspec/changes/archive/2026-11-30-invoice-line-product-variant/specs/shillinq-invoice-quick-draft/spec.md#requirement-req-iqd-010-a-quick-draft-line-can-be-picked-from-the-product-master-with-its-variant
 * @param {object} line The draft line; changed in place.
 * @param {object|null} product The picked catalogue product, or null.
 * @return {void}
 */
export function applyProductToLine(line, product) {
	if (!product) {
		line.productId = ''
		line.sellersItemId = ''
		return
	}
	line.productId = String(product.productId)
	line.sellersItemId = product.sku ? String(product.sku) : ''
	line.description = String(product.name || '')
	if (isSet(product.unitPrice)) {
		line.unitPrice = Number(product.unitPrice) || 0
	}
	if (isSet(product.taxRate) && LINE_VAT_RATES.includes(Number(product.taxRate))) {
		line.vatRate = Number(product.taxRate)
	}
}

/**
 * Fill a line from a picked variant of its product: the variant's code and
 * price (the product's when the variant has none) and a description naming
 * the variant. Picking no variant goes back to the product itself.
 *
 * @spec openspec/changes/archive/2026-11-30-invoice-line-product-variant/specs/shillinq-invoice-quick-draft/spec.md#requirement-req-iqd-010-a-quick-draft-line-can-be-picked-from-the-product-master-with-its-variant
 * @param {object} line The draft line; changed in place.
 * @param {object} product The line's catalogue product.
 * @param {object|null} variant The picked variant, or null.
 * @return {void}
 */
export function applyVariantToLine(line, product, variant) {
	if (!variant) {
		applyProductToLine(line, product)
		return
	}
	const productName = String(product?.name || '')
	const variantName = String(variant.name || variant.sku)
	line.sellersItemId = String(variant.sku)
	line.description =
		productName === '' || variantName.startsWith(productName)
			? variantName
			: `${productName}, ${variantName}`
	const price = isSet(variant.unitPrice) ? variant.unitPrice : product?.unitPrice
	if (isSet(price)) {
		line.unitPrice = Number(price) || 0
	}
}
