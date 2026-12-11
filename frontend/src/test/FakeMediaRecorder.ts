import { vi } from 'vitest';

/** A MediaRecorder that "records" `chunks` and emits them on stop, like the browser. */
export class FakeMediaRecorder {
  static instances: FakeMediaRecorder[] = [];
  static chunks: Blob[] = [new Blob(['voi'], { type: 'audio/webm' }), new Blob(['ce'])];
  state: 'inactive' | 'recording' = 'inactive';
  readonly mimeType = 'audio/webm;codecs=opus';
  ondataavailable: ((event: { data: Blob }) => void) | null = null;
  onstop: (() => void) | null = null;

  constructor(readonly stream: MediaStream) {
    FakeMediaRecorder.instances.push(this);
  }

  start(): void {
    this.state = 'recording';
  }

  stop(): void {
    this.state = 'inactive';
    FakeMediaRecorder.chunks.forEach((data) => this.ondataavailable?.({ data }));
    this.onstop?.();
  }
}

export interface FakeMicrophone {
  /** Every track the page opened; `stop` frees the microphone. */
  tracks: { stop: ReturnType<typeof vi.fn> }[];
  getUserMedia: ReturnType<typeof vi.fn<(constraints: MediaStreamConstraints) => Promise<unknown>>>;
}

/** Installs a fake MediaRecorder and microphone; `deny` makes the permission prompt refuse. */
export function installFakeMicrophone({ deny = false } = {}): FakeMicrophone {
  FakeMediaRecorder.instances = [];
  const microphone: FakeMicrophone = {
    tracks: [],
    getUserMedia: vi.fn<(constraints: MediaStreamConstraints) => Promise<unknown>>(),
  };
  microphone.getUserMedia.mockImplementation(() => {
    if (deny) {
      return Promise.reject(new DOMException('Permission denied', 'NotAllowedError'));
    }
    const track = { stop: vi.fn() };
    microphone.tracks.push(track);
    return Promise.resolve({ getTracks: () => [track] });
  });
  vi.stubGlobal('MediaRecorder', FakeMediaRecorder);
  Object.defineProperty(navigator, 'mediaDevices', {
    configurable: true,
    value: { getUserMedia: microphone.getUserMedia },
  });
  return microphone;
}

/** Leaves the browser without MediaRecorder nor microphone, like jsdom. */
export function uninstallFakeMicrophone(): void {
  vi.unstubAllGlobals();
  Reflect.deleteProperty(navigator, 'mediaDevices');
}
