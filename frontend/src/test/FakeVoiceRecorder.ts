import type {
  VoiceRecorder,
  VoiceRecording,
} from '@/features/suggestions/application/VoiceRecorder';

/** A microphone in memory: each recording resolves with `audio`. */
export class FakeVoiceRecorder implements VoiceRecorder {
  supported = true;
  /** When set, `start` rejects with it, like a denied permission. */
  startError: Error | null = null;
  audio = new Blob(['voice'], { type: 'audio/webm' });
  /** True while a recording holds the microphone. */
  recording = false;
  cancelled = 0;

  isSupported(): boolean {
    return this.supported;
  }

  start(): Promise<VoiceRecording> {
    if (this.startError !== null) {
      return Promise.reject(this.startError);
    }
    this.recording = true;
    return Promise.resolve({
      stop: () => {
        this.recording = false;
        return Promise.resolve(this.audio);
      },
      cancel: () => {
        this.recording = false;
        this.cancelled++;
      },
    });
  }
}
