import { createContext } from 'react';

import { createMatchMediaViewport } from './matchMediaViewport';
import type { Viewport } from './Viewport';

/** Defaults to the browser's window; tests provide a fake. */
export const ViewportContext = createContext<Viewport>(createMatchMediaViewport());
