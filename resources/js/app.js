/*
 * Shared JavaScript entry point.
 *
 * Livewire 4 bundles Alpine.js. We import both from Livewire's ESM build so there is
 * exactly one Alpine instance, which also lets us register Alpine plugins/stores here.
 * The layout therefore uses @livewireScriptConfig instead of @livewireScripts.
 */
import { Alpine, Livewire } from '../../vendor/livewire/livewire/dist/livewire.esm';

import './theme';
import './ui';
import './create-link';

Livewire.start();

export { Alpine };
