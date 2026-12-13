import type { Bilingual } from '../types';

/** Short helper so content files stay readable: b('عربي', 'English'). */
export const b = (ar: string, en: string): Bilingual => ({ ar, en });
