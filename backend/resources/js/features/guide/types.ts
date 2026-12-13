export type Bilingual = { ar: string; en: string };

export type GuideAudience = 'shop' | 'factory' | 'accountant';

export type GuideEntry = {
    id: string;
    /** Pathname prefixes this entry explains; the longest matching prefix wins. */
    paths: string[];
    /** Phrased as what the customer wants to do, e.g. "I bought stock, how do I add it?". */
    title: Bilingual;
    /** One sentence on why it helps, in plain business words. */
    benefit: Bilingual;
    steps: Bilingual[];
    tips?: Bilingual[];
    /** Kept for a future filter by business type. Not used for filtering yet. */
    audience?: GuideAudience[];
    /** Page the "Open page" button goes to. */
    href: string;
};

export type GuideSection = {
    id: string;
    title: Bilingual;
    /** One line telling the reader what lives in this section. */
    description?: Bilingual;
    entries: GuideEntry[];
};
