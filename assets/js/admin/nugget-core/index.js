/**
 * YayRevNuggetHighlight - single shared surface for select -> save -> highlight
 * nugget logic. Consumed two ways:
 *  - Vanilla admin pages: `<script type="module">` import (or window.YayRevNuggetHighlight).
 *  - apps/admin-settings (React/Vite): `import ... from '@nugget-core'` (see index.d.ts).
 */
export * from './offset-math.js';
export * from './render.js';
export * from './rest.js';
export * from './textarea-overlay.js';

import * as offsetMath from './offset-math.js';
import * as render from './render.js';
import * as rest from './rest.js';
import * as textareaOverlay from './textarea-overlay.js';

if (typeof window !== 'undefined') {
  window.YayRevNuggetHighlight = Object.assign({}, offsetMath, render, rest, textareaOverlay);
}
