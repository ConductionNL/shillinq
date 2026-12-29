/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The base manifest as the app sees it at boot: its page templates expanded
 * into concrete pages. Specs that walk `src/manifest.json` pages read this.
 *
 * @spec exclude test helper, not tied to one requirement
 */

import { createRequire } from 'module'
import { expandPageTemplates } from '../../../node_modules/@conduction/nextcloud-vue/src/utils/expandPageTemplates.js'

const require = createRequire(import.meta.url)

export const expandedBaseManifest = expandPageTemplates(require('../../../src/manifest.json'), { throwOnError: true }).manifest
