/**
 * The slice of PixiJS the games use. Importing named pieces (rather than the whole namespace) and
 * creating the WebGL renderer directly lets the host bundler leave out WebGPU, events, filters,
 * accessibility, meshes, text and the asset loaders (labels are DOM, drawn over the canvas). This module is only ever reached
 * through `loadPixi()`'s dynamic import, so it becomes one shared chunk, loaded on demand.
 */
import 'pixi.js/graphics';

export { Container, Graphics, GraphicsContext, Sprite, Texture, WebGLRenderer } from 'pixi.js';
