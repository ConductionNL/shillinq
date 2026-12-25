/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * REQ-IQD-010: a quick-draft line can be picked from the product master
 * (pipelinq's products, read through shillinq's catalogue) and, when the
 * product has variants, from its variants. The line then carries the
 * product, the item code (the variant's, else the product's) and its price;
 * the request forwards both, a line typed by hand forwards neither.
 *
 * @spec openspec/changes/archive/2026-11-30-invoice-line-product-variant/specs/shillinq-invoice-quick-draft/spec.md#requirement-req-iqd-010-a-quick-draft-line-can-be-picked-from-the-product-master-with-its-variant
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import InvoiceQuickDraftModal from '../../src/modals/InvoiceQuickDraftModal.vue'
import {
	applyProductToLine,
	applyVariantToLine,
	buildQuickDraftRequest,
	defaultDraftLine,
	productOptions,
	variantOptions,
} from '../../src/modals/invoiceQuickDraft.js'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/event-bus', () => ({ emit: vi.fn() }))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => '/index.php' + url }))

const shirt = {
	productId: 'p-shirt',
	sku: 'WS',
	name: 'Werkshirt',
	unitPrice: 20,
	taxRate: 21,
	variants: [
		{
			sku: 'WS-S',
			name: 'Werkshirt S',
			unitPrice: 20,
			attributes: { Maat: 'S' },
		},
		{ sku: 'WS-XL', name: 'XL', unitPrice: 24.5, attributes: { Maat: 'XL' } },
		{ sku: 'WS-M', name: 'M', unitPrice: null, attributes: { Maat: 'M' } },
	],
}
const advice = {
	productId: 'p-advice',
	sku: '',
	name: 'Advice hour',
	unitPrice: 95,
	taxRate: 6,
	variants: [],
}

/**
 * A fake modal with computeds as getters and methods bound.
 *
 * @return {object}
 */
function modal() {
	const self = { emitted: [] }
	for (const [name, method] of Object.entries(InvoiceQuickDraftModal.methods)) {
		self[name] = method.bind(self)
	}
	Object.assign(self, InvoiceQuickDraftModal.data.call(self))
	for (const [name, getter] of Object.entries(InvoiceQuickDraftModal.computed)) {
		Object.defineProperty(self, name, { get: getter.bind(self) })
	}
	self.$emit = (...args) => self.emitted.push(args)
	return self
}

describe('invoiceQuickDraft — product and variant options', () => {
	it('offers each named product by its id, with its code beside the name', () => {
		const options = productOptions({
			products: [shirt, advice, { productId: 'p-x' }, { name: 'No id' }, null],
		})

		expect(options.map((o) => [o.value, o.display])).toEqual([
			['p-shirt', 'Werkshirt (WS)'],
			['p-advice', 'Advice hour'],
		])
		expect(options[0].product).toBe(shirt)
	})

	it('offers nothing for a missing or unusable catalogue', () => {
		expect(productOptions(null)).toEqual([])
		expect(productOptions({ products: 'none' })).toEqual([])
	})

	it("offers a product's variants by name with the code as value", () => {
		expect(variantOptions(shirt).map((o) => [o.value, o.display])).toEqual([
			['WS-S', 'Werkshirt S'],
			['WS-XL', 'XL'],
			['WS-M', 'M'],
		])
		expect(variantOptions(advice)).toEqual([])
		expect(variantOptions(null)).toEqual([])
		expect(variantOptions({ variants: [{ name: 'no code' }] })).toEqual([])
	})
})

describe('invoiceQuickDraft — filling a line', () => {
	it('fills a line from a product: name, price, VAT rate and code', () => {
		const line = defaultDraftLine()

		applyProductToLine(line, shirt)

		expect(line).toEqual({
			description: 'Werkshirt',
			quantity: 1,
			unitPrice: 20,
			vatRate: 21,
			productId: 'p-shirt',
			sellersItemId: 'WS',
		})
	})

	it("keeps the line's VAT rate when the product's is not one the line offers, and has no code without one", () => {
		const line = { ...defaultDraftLine(), vatRate: 9 }

		applyProductToLine(line, advice)

		expect([line.vatRate, line.unitPrice, line.sellersItemId]).toEqual([
			9,
			95,
			'',
		])
	})

	it('fills a line from a variant: its code, its price and a name that says the variant', () => {
		const line = defaultDraftLine()
		applyProductToLine(line, shirt)

		applyVariantToLine(line, shirt, shirt.variants[1])
		expect([line.sellersItemId, line.unitPrice, line.description]).toEqual([
			'WS-XL',
			24.5,
			'Werkshirt, XL',
		])

		applyVariantToLine(line, shirt, shirt.variants[0])
		expect([line.sellersItemId, line.unitPrice, line.description]).toEqual([
			'WS-S',
			20,
			'Werkshirt S',
		])
	})

	it("gives a variant without a price the product's price", () => {
		const line = { ...defaultDraftLine(), unitPrice: 99 }

		applyVariantToLine(line, shirt, shirt.variants[2])

		expect([line.sellersItemId, line.unitPrice]).toEqual(['WS-M', 20])
	})

	it('goes back to the product when the variant is cleared, and unlinks the line when the product is', () => {
		const line = defaultDraftLine()
		applyProductToLine(line, shirt)
		applyVariantToLine(line, shirt, shirt.variants[1])

		applyVariantToLine(line, shirt, null)
		expect([line.sellersItemId, line.unitPrice, line.description]).toEqual([
			'WS',
			20,
			'Werkshirt',
		])

		applyProductToLine(line, null)
		expect([
			line.productId,
			line.sellersItemId,
			line.description,
			line.unitPrice,
		]).toEqual(['', '', 'Werkshirt', 20])
	})

	it('sends the product and the item code of a picked line, and neither for a typed one', () => {
		const picked = defaultDraftLine()
		applyProductToLine(picked, shirt)
		applyVariantToLine(picked, shirt, shirt.variants[1])
		const typed = {
			description: 'Travel',
			quantity: 1,
			unitPrice: 30,
			vatRate: 21,
			productId: '',
			sellersItemId: '',
		}

		const { lines } = buildQuickDraftRequest({
			customerId: 'C-1',
			invoiceDate: '2026-11-30',
			lines: [picked, typed],
		})

		expect(lines).toEqual([
			{
				description: 'Werkshirt, XL',
				quantity: 1,
				unitPrice: 24.5,
				vatRate: 21,
				productId: 'p-shirt',
				sellersItemId: 'WS-XL',
			},
			{ description: 'Travel', quantity: 1, unitPrice: 30, vatRate: 21 },
		])
	})
})

describe('InvoiceQuickDraftModal — product pickers', () => {
	beforeEach(() => {
		axios.get.mockReset()
	})

	it('loads the catalogue and treats a failure as no products', async () => {
		const vm = modal()
		axios.get.mockResolvedValueOnce({ data: { products: [shirt] } })
		await vm.fetchProducts()
		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/shillinq/api/inventory/products',
		)
		expect(vm.productChoices.map((o) => o.value)).toEqual(['p-shirt'])

		axios.get.mockRejectedValueOnce(new Error('down'))
		await vm.fetchProducts()
		expect(vm.productChoices).toEqual([])
	})

	it('loads the catalogue when the dialog opens', async () => {
		axios.get.mockResolvedValue({ data: { products: [advice] } })
		const vm = modal()

		InvoiceQuickDraftModal.watch.open.handler.call(vm, true)

		await vi.waitFor(() =>
			expect(vm.productChoices.map((o) => o.value)).toEqual(['p-advice']),
		)
	})

	it('picks a product and a variant onto a line and shows what was picked', () => {
		const vm = modal()
		vm.productChoices = productOptions({ products: [shirt, advice] })
		const line = vm.form.lines[0]

		expect([
			vm.productOptionFor(line),
			vm.variantChoicesFor(line),
			vm.variantOptionFor(line),
		]).toEqual([null, [], null])

		vm.onProductSelected(line, vm.productChoices[0])
		expect(vm.productOptionFor(line).value).toBe('p-shirt')
		expect(vm.variantChoicesFor(line).map((o) => o.value)).toEqual([
			'WS-S',
			'WS-XL',
			'WS-M',
		])
		expect(vm.variantOptionFor(line)).toBe(null)

		vm.onVariantSelected(line, vm.variantChoicesFor(line)[1])
		expect(vm.variantOptionFor(line).value).toBe('WS-XL')
		expect([line.description, line.unitPrice, line.sellersItemId]).toEqual([
			'Werkshirt, XL',
			24.5,
			'WS-XL',
		])

		vm.onVariantSelected(line, null)
		expect(line.sellersItemId).toBe('WS')

		vm.onProductSelected(line, null)
		expect([vm.productOptionFor(line), line.productId]).toEqual([null, ''])
	})
})
