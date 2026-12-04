type Forms = { one: string; two: string; few: string; many: string };

type CurrencyNames = { major: Forms; minor: Forms; english: { major: string; minor: string } };

const currencies: Record<string, CurrencyNames> = {
    ILS: {
        major: { one: 'شيكل', two: 'شيكلان', few: 'شواكل', many: 'شيكلاً' },
        minor: { one: 'أغورة', two: 'أغورتان', few: 'أغورات', many: 'أغورة' },
        english: { major: 'shekels', minor: 'agorot' },
    },
    JOD: {
        major: { one: 'دينار', two: 'ديناران', few: 'دنانير', many: 'ديناراً' },
        minor: { one: 'فلس', two: 'فلسان', few: 'فلوس', many: 'فلساً' },
        english: { major: 'dinars', minor: 'fils' },
    },
    USD: {
        major: { one: 'دولار', two: 'دولاران', few: 'دولارات', many: 'دولاراً' },
        minor: { one: 'سنت', two: 'سنتان', few: 'سنتات', many: 'سنتاً' },
        english: { major: 'dollars', minor: 'cents' },
    },
    EUR: {
        major: { one: 'يورو', two: 'يورو', few: 'يورو', many: 'يورو' },
        minor: { one: 'سنت', two: 'سنتان', few: 'سنتات', many: 'سنتاً' },
        english: { major: 'euros', minor: 'cents' },
    },
    SAR: {
        major: { one: 'ريال', two: 'ريالان', few: 'ريالات', many: 'ريالاً' },
        minor: { one: 'هللة', two: 'هللتان', few: 'هللات', many: 'هللة' },
        english: { major: 'riyals', minor: 'halalas' },
    },
    AED: {
        major: { one: 'درهم', two: 'درهمان', few: 'دراهم', many: 'درهماً' },
        minor: { one: 'فلس', two: 'فلسان', few: 'فلوس', many: 'فلساً' },
        english: { major: 'dirhams', minor: 'fils' },
    },
    EGP: {
        major: { one: 'جنيه', two: 'جنيهان', few: 'جنيهات', many: 'جنيهاً' },
        minor: { one: 'قرش', two: 'قرشان', few: 'قروش', many: 'قرشاً' },
        english: { major: 'pounds', minor: 'piastres' },
    },
};

const onesMasculine = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة', 'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];
const tens = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];
const hundreds = ['', 'مائة', 'مائتان', 'ثلاثمائة', 'أربعمائة', 'خمسمائة', 'ستمائة', 'سبعمائة', 'ثمانمائة', 'تسعمائة'];

const scales: Array<{ one: string; two: string; few: string; many: string }> = [
    { one: '', two: '', few: '', many: '' },
    { one: 'ألف', two: 'ألفان', few: 'آلاف', many: 'ألفاً' },
    { one: 'مليون', two: 'مليونان', few: 'ملايين', many: 'مليوناً' },
    { one: 'مليار', two: 'ملياران', few: 'مليارات', many: 'مليار' },
];

const englishOnes = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
const englishTens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
const englishScales = ['', 'thousand', 'million', 'billion'];

function arabicBelowThousand(value: number): string {
    const parts: string[] = [];
    const hundred = Math.floor(value / 100);
    const rest = value % 100;

    if (hundred > 0) {
        parts.push(hundreds[hundred]);
    }

    if (rest > 0) {
        if (rest < 20) {
            parts.push(onesMasculine[rest]);
        } else {
            const unit = rest % 10;

            parts.push(unit > 0 ? `${onesMasculine[unit]} و${tens[Math.floor(rest / 10)]}` : tens[Math.floor(rest / 10)]);
        }
    }

    return parts.join(' و');
}

function pick(forms: Forms, count: number): string {
    if (count === 1) {
        return forms.one;
    }

    if (count === 2) {
        return forms.two;
    }

    const lastTwo = count % 100;

    if (lastTwo >= 3 && lastTwo <= 10) {
        return forms.few;
    }

    return lastTwo >= 11 ? forms.many : forms.one;
}

function arabicInteger(value: number): string {
    if (value === 0) {
        return 'صفر';
    }

    const groups: number[] = [];
    let remaining = value;

    while (remaining > 0) {
        groups.push(remaining % 1000);
        remaining = Math.floor(remaining / 1000);
    }

    const words: string[] = [];

    for (let index = groups.length - 1; index >= 0; index--) {
        const group = groups[index];

        if (group === 0) {
            continue;
        }

        if (index === 0) {
            words.push(arabicBelowThousand(group));
        } else if (group === 1 || group === 2) {
            words.push(group === 1 ? scales[index].one : scales[index].two);
        } else {
            words.push(`${arabicBelowThousand(group)} ${pick(scales[index], group)}`);
        }
    }

    return words.join(' و');
}

function englishBelowThousand(value: number): string {
    const parts: string[] = [];

    if (value >= 100) {
        parts.push(`${englishOnes[Math.floor(value / 100)]} hundred`);
    }

    const rest = value % 100;

    if (rest > 0) {
        parts.push(rest < 20 ? englishOnes[rest] : `${englishTens[Math.floor(rest / 10)]}${rest % 10 > 0 ? `-${englishOnes[rest % 10]}` : ''}`);
    }

    return parts.join(' ');
}

function englishInteger(value: number): string {
    if (value === 0) {
        return 'zero';
    }

    const words: string[] = [];
    let scale = 0;
    let remaining = value;

    while (remaining > 0) {
        const group = remaining % 1000;

        if (group > 0) {
            words.unshift(`${englishBelowThousand(group)}${englishScales[scale] ? ` ${englishScales[scale]}` : ''}`);
        }

        remaining = Math.floor(remaining / 1000);
        scale++;
    }

    return words.join(' ');
}

/**
 * An amount written out for the foot of an invoice, e.g. "ألف ومائتان وخمسون شيكلاً فقط لا غير".
 * Amounts have at most two decimals; a currency without a known name falls back to its code.
 */
export function amountInWords(amount: number | string, currency: string, arabic: boolean): string {
    const value = Math.abs(Number(amount));

    if (! Number.isFinite(value)) {
        return '';
    }

    const cents = Math.round(value * 100);
    const major = Math.floor(cents / 100);
    const minor = cents % 100;
    const names = currencies[currency.toUpperCase()];

    if (arabic) {
        const majorName = names ? pick(names.major, major) : currency;
        const minorName = names ? pick(names.minor, minor) : '';
        const majorText = major === 0 && minor > 0 ? '' : `${arabicInteger(major)} ${majorName}`.trim();
        const minorText = minor > 0 ? `${arabicInteger(minor)} ${minorName}`.trim() : '';

        return `${[majorText, minorText].filter(Boolean).join(' و')} فقط لا غير`;
    }

    const majorName = names ? names.english.major : currency;
    const minorName = names ? names.english.minor : '';
    const majorText = major === 0 && minor > 0 ? '' : `${englishInteger(major)} ${majorName}`.trim();
    const minorText = minor > 0 ? `${englishInteger(minor)} ${minorName}`.trim() : '';

    return `${[majorText, minorText].filter(Boolean).join(' and ')} only`;
}
