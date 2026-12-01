/**
 * @rafflelabs/iw-games: the shared kit and the game registry.
 * Importing this module is safe on the server: nothing here touches window, document or a canvas
 * until a component is mounted in a browser. Game code lives in separate chunks
 * (`@rafflelabs/iw-games/games/<id>`), loaded on demand by <InstantWinGame>.
 */
export * from './kit/contract';
export * from './kit/adapter';
export * from './kit/config';
export * from './kit/theme';
export * from './kit/rng';
export * from './kit/sound';
export * from './kit/game';
export { GameHost, createGame, useReducedMotion, winTotal } from './kit/GameHost';
export { GamePreview, SAMPLE_TIERS } from './kit/GamePreview';
export type { GamePreviewProps, PreviewDevice } from './kit/GamePreview';
export { Celebration, intensityFor } from './kit/Celebration';
export { useSteps, IDLE_MS } from './kit/steps';
export { Sym } from './kit/Sym';
export { SYMBOLS, SYMBOL_IDS } from './art/symbols';
export { GAMES, gameEntry } from './registry';
export type { GameEntry } from './registry';
export { InstantWinGame } from './InstantWinGame';
