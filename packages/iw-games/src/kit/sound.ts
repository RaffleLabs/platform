/**
 * Sound manager (Web Audio). Every sound is an entry in a manifest; swapping the manifest for one
 * that points at licensed files is all that is needed to change the pack. The defaults are
 * synthesised in code (see ASSETS.md), so the package ships no audio files.
 *
 * Nothing here touches the browser until `unlock()` or `play()` is called from a user gesture.
 */
export const SOUND_NAMES = [
  'tap',
  'tick',
  'spin',
  'scratch',
  'pop',
  'smash',
  'whack',
  'drop',
  'bounce',
  'reveal',
  'win-small',
  'win-big',
  'lose',
] as const;
export type SoundName = (typeof SOUND_NAMES)[number];

/** One synthesised voice. Frequencies in Hz, times in seconds. */
export type SynthVoice = {
  wave: OscillatorType | 'noise';
  from: number;
  to?: number;
  dur: number;
  gain?: number;
  delay?: number;
};
export type SoundSource = { synth: readonly SynthVoice[] } | { url: string; gain?: number };
export type SoundManifest = Record<SoundName, SoundSource>;

const chime = (notes: number[], gap: number, dur: number, gain = 0.18): SynthVoice[] =>
  notes.map((from, i) => ({ wave: 'triangle' as const, from, dur, gain, delay: i * gap }));

export const defaultManifest: SoundManifest = {
  tap: { synth: [{ wave: 'sine', from: 520, to: 340, dur: 0.06, gain: 0.2 }] },
  tick: { synth: [{ wave: 'square', from: 1400, to: 900, dur: 0.025, gain: 0.07 }] },
  spin: { synth: [{ wave: 'sawtooth', from: 140, to: 420, dur: 0.5, gain: 0.07 }] },
  scratch: { synth: [{ wave: 'noise', from: 3800, to: 2400, dur: 0.07, gain: 0.1 }] },
  pop: { synth: [{ wave: 'sine', from: 320, to: 880, dur: 0.09, gain: 0.22 }] },
  smash: {
    synth: [
      { wave: 'noise', from: 1800, to: 200, dur: 0.35, gain: 0.3 },
      { wave: 'sine', from: 160, to: 50, dur: 0.3, gain: 0.3 },
    ],
  },
  whack: {
    synth: [
      { wave: 'sine', from: 240, to: 70, dur: 0.12, gain: 0.3 },
      { wave: 'noise', from: 900, to: 300, dur: 0.06, gain: 0.14 },
    ],
  },
  drop: { synth: [{ wave: 'sine', from: 700, to: 240, dur: 0.18, gain: 0.16 }] },
  bounce: { synth: [{ wave: 'triangle', from: 980, to: 760, dur: 0.045, gain: 0.12 }] },
  reveal: { synth: chime([660, 880], 0.07, 0.16, 0.14) },
  'win-small': { synth: chime([523, 659, 784], 0.09, 0.22) },
  'win-big': { synth: chime([523, 659, 784, 1047, 1319, 1568], 0.085, 0.4, 0.2) },
  lose: { synth: chime([392, 330], 0.16, 0.26, 0.1) },
};

export const MUTE_STORAGE_KEY = 'iw-games:muted';

type Ctx = AudioContext;
export type SoundOptions = {
  manifest?: SoundManifest;
  /** Injected in tests. */
  createContext?: () => Ctx;
  storage?: Pick<Storage, 'getItem' | 'setItem'> | null;
};

export class SoundManager {
  private manifest: SoundManifest;
  private ctx: Ctx | null = null;
  private buffers = new Map<string, AudioBuffer | 'loading' | 'failed'>();
  private noise: AudioBuffer | null = null;
  private musicTimer: ReturnType<typeof setInterval> | null = null;
  private createContext: (() => Ctx) | undefined;
  private storage: Pick<Storage, 'getItem' | 'setItem'> | null | undefined;
  private mutedValue: boolean | null = null;
  /** Operator switch: when false nothing ever plays, whatever the player's toggle says. */
  enabled = true;
  /** Count of sounds actually started, by name. Used by tests. */
  played: Partial<Record<SoundName, number>> = {};

  constructor(opts: SoundOptions = {}) {
    this.manifest = opts.manifest ?? defaultManifest;
    this.createContext = opts.createContext;
    this.storage = opts.storage;
  }

  private store() {
    if (this.storage !== undefined) return this.storage;
    try {
      return typeof localStorage === 'undefined' ? null : localStorage;
    } catch {
      return null;
    }
  }

  /** The player's remembered choice. */
  get muted(): boolean {
    if (this.mutedValue === null) {
      try {
        this.mutedValue = this.store()?.getItem(MUTE_STORAGE_KEY) === '1';
      } catch {
        this.mutedValue = false;
      }
    }
    return this.mutedValue;
  }

  setMuted(muted: boolean) {
    this.mutedValue = muted;
    try {
      this.store()?.setItem(MUTE_STORAGE_KEY, muted ? '1' : '0');
    } catch {
      /* private mode: the choice lasts for this page only */
    }
    if (muted) this.stopMusic();
  }

  setManifest(manifest: SoundManifest) {
    this.manifest = manifest;
    this.buffers.clear();
  }

  get unlocked() {
    return this.ctx !== null && this.ctx.state === 'running';
  }

  /** Call from the first tap. Safe to call repeatedly. */
  unlock() {
    try {
      if (!this.ctx) {
        const make =
          this.createContext ??
          (() => {
            const w = globalThis as unknown as {
              AudioContext?: typeof AudioContext;
              webkitAudioContext?: typeof AudioContext;
            };
            const C = w.AudioContext ?? w.webkitAudioContext;
            if (!C) throw new Error('no Web Audio');
            return new C();
          });
        this.ctx = make();
      }
      if (this.ctx.state === 'suspended') void this.ctx.resume();
    } catch {
      this.ctx = null;
    }
  }

  play(name: SoundName) {
    if (!this.enabled || this.muted || !this.ctx || this.ctx.state !== 'running') return;
    const source = this.manifest[name];
    if (!source) return;
    try {
      if ('synth' in source) for (const v of source.synth) this.voice(v);
      else this.sample(source.url, source.gain ?? 1);
      this.played[name] = (this.played[name] ?? 0) + 1;
    } catch {
      /* sound must never break a reveal */
    }
  }

  /** A short buzz on phones that support it. Wins only; respects mute. */
  vibrate(pattern: number | number[]) {
    if (!this.enabled || this.muted) return;
    try {
      (globalThis.navigator as Navigator | undefined)?.vibrate?.(pattern);
    } catch {
      /* unsupported */
    }
  }

  private voice(v: SynthVoice) {
    const ctx = this.ctx!;
    const t0 = ctx.currentTime + (v.delay ?? 0);
    const gain = ctx.createGain();
    const peak = v.gain ?? 0.2;
    gain.gain.setValueAtTime(0.0001, t0);
    gain.gain.exponentialRampToValueAtTime(peak, t0 + 0.008);
    gain.gain.exponentialRampToValueAtTime(0.0001, t0 + v.dur);
    gain.connect(ctx.destination);
    if (v.wave === 'noise') {
      if (!this.noise) {
        const len = Math.floor(ctx.sampleRate * 0.5);
        this.noise = ctx.createBuffer(1, len, ctx.sampleRate);
        const data = this.noise.getChannelData(0);
        // A fixed LCG, so the noise burst is the same every time (no Math.random anywhere).
        let s = 22222;
        for (let i = 0; i < len; i++) {
          s = (s * 16807) % 2147483647;
          data[i] = (s / 2147483647) * 2 - 1;
        }
      }
      const src = ctx.createBufferSource();
      src.buffer = this.noise;
      const filter = ctx.createBiquadFilter();
      filter.type = 'bandpass';
      filter.frequency.setValueAtTime(v.from, t0);
      if (v.to) filter.frequency.exponentialRampToValueAtTime(v.to, t0 + v.dur);
      src.connect(filter);
      filter.connect(gain);
      src.start(t0);
      src.stop(t0 + v.dur + 0.02);
    } else {
      const osc = ctx.createOscillator();
      osc.type = v.wave;
      osc.frequency.setValueAtTime(v.from, t0);
      if (v.to) osc.frequency.exponentialRampToValueAtTime(v.to, t0 + v.dur);
      osc.connect(gain);
      osc.start(t0);
      osc.stop(t0 + v.dur + 0.02);
    }
  }

  private sample(url: string, gainValue: number) {
    const ctx = this.ctx!;
    const cached = this.buffers.get(url);
    if (cached === undefined) {
      this.buffers.set(url, 'loading');
      fetch(url)
        .then((r) => r.arrayBuffer())
        .then((data) => ctx.decodeAudioData(data))
        .then((buf) => this.buffers.set(url, buf))
        .catch(() => this.buffers.set(url, 'failed'));
      return;
    }
    if (typeof cached === 'string') return;
    const src = ctx.createBufferSource();
    src.buffer = cached;
    const gain = ctx.createGain();
    gain.gain.value = gainValue;
    src.connect(gain);
    gain.connect(ctx.destination);
    src.start();
  }

  /** Background music: a quiet generated loop. Off unless the operator turns it on. */
  startMusic() {
    if (this.musicTimer || !this.enabled || this.muted) return;
    const notes = [262, 330, 392, 330, 294, 370, 440, 370];
    let i = 0;
    this.musicTimer = setInterval(() => {
      if (this.ctx?.state === 'running' && !this.muted) {
        this.voice({ wave: 'sine', from: notes[i % notes.length]!, dur: 0.32, gain: 0.035 });
      }
      i++;
    }, 360);
  }

  stopMusic() {
    if (this.musicTimer) clearInterval(this.musicTimer);
    this.musicTimer = null;
  }

  dispose() {
    this.stopMusic();
    void this.ctx?.close?.();
    this.ctx = null;
  }
}
