import type { VoiceRecorder, VoiceRecording } from '../application/VoiceRecorder';

/** Records from the browser microphone with MediaRecorder, in the browser's own format. */
export function createMediaRecorderVoiceRecorder(): VoiceRecorder {
  return {
    // Both are missing in old browsers, and mediaDevices outside a secure context (plain HTTP).
    isSupported: () =>
      typeof MediaRecorder !== 'undefined' &&
      typeof (navigator.mediaDevices as MediaDevices | undefined)?.getUserMedia === 'function',

    async start(): Promise<VoiceRecording> {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
      const recorder = new MediaRecorder(stream);
      let chunks: Blob[] = [];
      const release = () => {
        stream.getTracks().forEach((track) => {
          track.stop();
        });
      };
      recorder.ondataavailable = (event) => {
        chunks.push(event.data);
      };
      recorder.start();

      return {
        stop: () =>
          new Promise((resolve) => {
            recorder.onstop = () => {
              const audio = new Blob(chunks, { type: recorder.mimeType });
              chunks = [];
              release();
              resolve(audio);
            };
            recorder.stop();
          }),
        cancel: () => {
          recorder.ondataavailable = null;
          recorder.onstop = null;
          if (recorder.state !== 'inactive') {
            recorder.stop();
          }
          chunks = [];
          release();
        },
      };
    },
  };
}
