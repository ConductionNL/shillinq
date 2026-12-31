/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The sentence to show for a failed request: a refusal carries its words in
 * `message` and a stable slug in `error`; older or fixed-text bodies carry
 * only `error`. Without either, the caller's fallback.
 *
 * @param {object} error The request error.
 * @param {string} fallback The text when the answer names none.
 * @return {string} The sentence.
 * @spec openspec/specs/security-endpoint-guards/spec.md#requirement-req-003-exception-responses-shall-not-leak-raw-exception-text
 */
export function refusalText(error, fallback) {
	const data = error?.response?.data ?? {}
	return data.message || data.error || fallback
}
