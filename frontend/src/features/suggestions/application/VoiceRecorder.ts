/** A recording in progress; the audio exists only until it is uploaded (PD-204). */
export interface VoiceRecording {
  /** Ends the recording and frees the microphone; resolves with the audio. */
  stop(): Promise<Blob>;
  /** Ends the recording, frees the microphone and drops the audio. */
  cancel(): void;
}

/** Port to the browser microphone, implemented in infrastructure/. */
export interface VoiceRecorder {
  /** False when the browser cannot record (no MediaRecorder or no microphone API). */
  isSupported(): boolean;
  /** Rejects when the user denies the microphone or the browser cannot open it. */
  start(): Promise<VoiceRecording>;
}
