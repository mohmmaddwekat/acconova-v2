import { ModalPortal } from '@/components/feedback/ModalPortal';
import type { ReactNode } from 'react';

const ones = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة', 'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];
const tens = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];
const hundreds = ['', 'مئة', 'مئتان', 'ثلاثمئة', 'أربعمئة', 'خمسمئة', 'ستمئة', 'سبعمئة', 'ثمانمئة', 'تسعمئة'];

function belowThousand(value: number): string {
    const parts: string[] = [];
    const hundred = Math.floor(value / 100);
    const rest = value % 100;

    if (hundred > 0) {
        parts.push(hundreds[hundred]);
    }

    if (rest > 0) {
        if (rest < 20) {
            parts.push(ones[rest]);
        } else {
            const unit = rest % 10;

            parts.push(unit > 0 ? ones[unit] + ' و' + tens[Math.floor(rest / 10)] : tens[Math.floor(rest / 10)]);
        }
    }

    return parts.join(' و');
}

const scales: Array<{ size: number; one: string; two: string; few: string; many: string }> = [
    { size: 1_000_000_000, one: 'مليار', two: 'ملياران', few: 'مليارات', many: 'مليار' },
    { size: 1_000_000, one: 'مليون', two: 'مليونان', few: 'ملايين', many: 'مليون' },
    { size: 1_000, one: 'ألف', two: 'ألفان', few: 'آلاف', many: 'ألف' },
];

/** Whole number in Arabic words (up to billions). */
export function integerInArabicWords(value: number): string {
    let remaining = Math.floor(Math.abs(value));

    if (remaining === 0) {
        return 'صفر';
    }

    const parts: string[] = [];

    for (const scale of scales) {
        const count = Math.floor(remaining / scale.size);

        remaining %= scale.size;

        if (count === 0) {
            continue;
        }

        if (count === 1) {
            parts.push(scale.one);
        } else if (count === 2) {
            parts.push(scale.two);
        } else if (count <= 10) {
            parts.push(belowThousand(count) + ' ' + scale.few);
        } else {
            parts.push(belowThousand(count) + ' ' + scale.many);
        }
    }

    if (remaining > 0) {
        parts.push(belowThousand(remaining));
    }

    return parts.join(' و');
}

/** "ألف ومئتان وخمسون شيكلاً وخمسة وعشرون أغورة فقط لا غير". */
export function amountInArabicWords(amount: number): string {
    const total = Math.round(Math.abs(amount) * 100);
    const whole = Math.floor(total / 100);
    const cents = total % 100;
    const wholeText = whole === 1 ? 'شيكل واحد' : whole === 2 ? 'شيكلان' : integerInArabicWords(whole) + (whole >= 3 && whole <= 10 ? ' شواكل' : whole === 0 ? ' شيكل' : ' شيكلاً');
    const centsText = cents > 0 ? ' و' + integerInArabicWords(cents) + ' أغورة' : '';

    return wholeText + centsText + ' فقط لا غير';
}

export function formatQuantity(value: number | string | null | undefined): string {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    return String(Number(value));
}

export function formatMoney(value: number | string): string {
    return Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

/**
 * Print-only A4 sheet. It is rendered straight under <body> so the page width is the paper width, every other
 * element is removed from the printout, and the page margin is 0 so the browser prints no date/title header or
 * footer; the visible margin is padding on the sheet itself.
 */
export function PrintSheet({ className, children }: { className: string; children: ReactNode }) {
    const css = ' print {  { size: A4; margin: 0; } html, body { background: white !important; margin: 0 !important; } body > *:not(.'
        + className + ') { display: none !important; } .'
        + className + ' { display: block !important; position: static !important; width: 100% !important; padding: 12mm !important; box-sizing: border-box !important; box-decoration-break: clone !important; -webkit-box-decoration-break: clone !important; } }';

    return (
        <ModalPortal>
            <div dir="rtl" className={className + ' hidden bg-white text-[#172b4d] print:block'}>
                <style>{css}</style>
                {children}
            </div>
        </ModalPortal>
    );
}

export const sheetCell = 'border border-slate-500 px-2 py-2 text-center';
