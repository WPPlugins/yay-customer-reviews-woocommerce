/**
 * Type surface for the shared nugget-core module (assets/js/admin/nugget-core/index.js).
 * Hand-written mirror of the JS exports — keep signatures in sync when index.js changes.
 */

export interface NuggetRange {
  start: number;
  end: number;
  id: number;
}

export interface SelectionOffsets {
  start: number;
  end: number;
  text: string;
}

export interface RestConfig {
  restUrl: string;
  nonce: string;
}

// offset-math.js
export function normalize(text: string): string;
export function buildOffsetMap(raw: string): number[];
export function normToRawRange(
  map: number[],
  raw: string,
  normStart: number,
  normEnd: number
): { start: number; end: number } | null;
export function selectionToOffsets(container: HTMLElement, selection: Selection | null): SelectionOffsets | null;
export function textareaSelectionToOffsets(textarea: HTMLTextAreaElement): SelectionOffsets | null;
export function intersects(aStart: number, aEnd: number, bStart: number, bEnd: number): boolean;

// render.js
export function buildHighlightHtml(raw: string, ranges: NuggetRange[]): string;
export function clearHighlights(container: HTMLElement): void;
export function highlightRanges(container: HTMLElement, ranges: NuggetRange[]): void;
export function htmlToPlain(html: string): string;

// rest.js
export function joinRestUrl(base: string, path: string): string;
export function restRequest<T = unknown>(config: RestConfig, path: string, options?: RequestInit): Promise<T>;

// textarea-overlay.js
export function mount(target: HTMLTextAreaElement): void;
export function render(ranges: Array<{ start: number; end: number }>): void;
