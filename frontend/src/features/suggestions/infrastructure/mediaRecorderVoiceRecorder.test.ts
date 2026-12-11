import { afterEach, describe, expect, it } from 'vitest';

import {
  FakeMediaRecorder,
  installFakeMicrophone,
  uninstallFakeMicrophone,
} from '@/test/FakeMediaRecorder';

import { createMediaRecorderVoiceRecorder } from './mediaRecorderVoiceRecorder';

describe('mediaRecorderVoiceRecorder', () => {
  afterEach(() => {
    uninstallFakeMicrophone();
  });

  it('is not supported without MediaRecorder', () => {
    expect(createMediaRecorderVoiceRecorder().isSupported()).toBe(false);
  });

  it('is supported with MediaRecorder and a microphone', () => {
    installFakeMicrophone();

    expect(createMediaRecorderVoiceRecorder().isSupported()).toBe(true);
  });

  it('asks for the microphone only and records from it', async () => {
    const microphone = installFakeMicrophone();

    await createMediaRecorderVoiceRecorder().start();

    expect(microphone.getUserMedia).toHaveBeenCalledWith({ audio: true });
    expect(FakeMediaRecorder.instances[0]?.state).toBe('recording');
  });

  it('resolves with the recorded audio on stop and frees the microphone', async () => {
    const microphone = installFakeMicrophone();
    const recording = await createMediaRecorderVoiceRecorder().start();

    const audio = await recording.stop();

    expect(audio.type).toBe('audio/webm;codecs=opus');
    expect(await audio.text()).toBe('voice');
    expect(microphone.tracks[0]?.stop).toHaveBeenCalled();
  });

  it('frees the microphone and drops the audio on cancel', async () => {
    const microphone = installFakeMicrophone();
    const recording = await createMediaRecorderVoiceRecorder().start();

    recording.cancel();

    expect(FakeMediaRecorder.instances[0]?.state).toBe('inactive');
    expect(microphone.tracks[0]?.stop).toHaveBeenCalled();
  });

  it('rejects when the microphone is denied', async () => {
    installFakeMicrophone({ deny: true });

    await expect(createMediaRecorderVoiceRecorder().start()).rejects.toThrow();
  });
});
