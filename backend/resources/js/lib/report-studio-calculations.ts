export type FormulaDefinition = {
    id: string;
    name: string;
    expression: string;
};

export type PivotConfiguration = {
    row: string;
    column: string;
    value: string;
    aggregation: 'sum' | 'avg' | 'count';
};

function evaluateFormula(
    expression: string,
    row: Record<string, unknown>,
): number | null {
    const tokens: string[] = [];
    const regex = /\s*(\[[^\]]+\]|\d+(?:\.\d+)?|[()+\-*/])\s*/g;
    let cursor = 0;
    let match: RegExpExecArray | null;

    while ((match = regex.exec(expression)) !== null) {
        if (match.index !== cursor) {
            const skipped = expression.slice(cursor, match.index).trim();

            if (skipped !== '') {
                return null;
            }
        }

        tokens.push(match[1]);
        cursor = regex.lastIndex;
    }

    if (expression.slice(cursor).trim() !== '' || tokens.length === 0) {
        return null;
    }

    let index = 0;

    const parseFactor = (): number | null => {
        const token = tokens[index];

        if (token === undefined) {
            return null;
        }

        if (token === '-') {
            index++;
            const next = parseFactor();

            return next === null
                ? null
                : -next;
        }

        if (token === '(') {
            index++;
            const value = parseExpression();

            if (tokens[index] !== ')') {
                return null;
            }

            index++;

            return value;
        }

        if (token.startsWith('[') && token.endsWith(']')) {
            index++;
            const key = token.slice(1, -1);
            const raw = row[key];
            if (raw === null || raw === undefined || raw === '') return null;
            const value = Number(raw);

            return Number.isFinite(value) ? value : null;
        }

        if (/^\d+(\.\d+)?$/.test(token)) {
            index++;

            return Number(token);
        }

        return null;
    };

    const parseTerm = (): number | null => {
        let value = parseFactor();

        if (value === null) {
            return null;
        }

        while (
            tokens[index] === '*'
            || tokens[index] === '/'
        ) {
            const operator = tokens[index];
            index++;
            const right = parseFactor();

            if (right === null) {
                return null;
            }

            if (operator === '/') {
                if (right === 0) {
                    return null;
                }

                value /= right;
            } else {
                value *= right;
            }
        }

        return value;
    };

    const parseExpression = (): number | null => {
        let value = parseTerm();

        if (value === null) {
            return null;
        }

        while (
            tokens[index] === '+'
            || tokens[index] === '-'
        ) {
            const operator = tokens[index];
            index++;
            const right = parseTerm();

            if (right === null) {
                return null;
            }

            value = operator === '+'
                ? value + right
                : value - right;
        }

        return value;
    };

    const value = parseExpression();

    if (
        value === null
        || index !== tokens.length
        || ! Number.isFinite(value)
    ) {
        return null;
    }

    return value;
}

export function applyFormulas(
    rows: Array<Record<string, unknown>>,
    formulas: FormulaDefinition[],
): Array<Record<string, unknown>> {
    return rows.map(source => {
        const row = { ...source };

        formulas.forEach(formula => {
            row[formula.name] =
                evaluateFormula(
                    formula.expression,
                    row,
                );
        });

        return row;
    });
}

export function buildPivot(
    rows: Array<Record<string, unknown>>,
    config: PivotConfiguration,
): {
    columns: string[];
    rows: Array<{
        label: string;
        values: Record<string, number | null>;
    }>;
} | null {
    if (
        ! config.row
        || ! config.value
    ) {
        return null;
    }

    const buckets =
        new Map<
            string,
            Map<
                string,
                {
                    sum: number;
                    count: number;
                    unknown: boolean;
                }
            >
        >();
    const columns =
        new Set<string>();

    rows.forEach(row => {
        const rowKey = String(
            row[config.row]
            ?? '—',
        );
        const columnKey =
            config.column
                ? String(
                    row[
                        config.column
                    ]
                    ?? '—',
                )
                : 'Total';

        columns.add(columnKey);

        const rowBucket =
            buckets.get(rowKey)
            ?? new Map();

        const cell =
            rowBucket.get(
                columnKey,
            )
            ?? {
                sum: 0,
                count: 0,
                unknown: false,
            };

        const raw = row[config.value];
        cell.unknown ||= raw === null || raw === undefined || raw === '' || !Number.isFinite(Number(raw));
        const numeric =
            Number(
                row[
                    config.value
                ]
                ?? 0,
            );

        cell.sum +=
            Number.isFinite(numeric)
                ? numeric
                : 0;
        cell.count += 1;

        rowBucket.set(
            columnKey,
            cell,
        );
        buckets.set(
            rowKey,
            rowBucket,
        );
    });

    const pivotColumns =
        Array.from(columns);

    return {
        columns:
            pivotColumns,
        rows:
            Array.from(
                buckets.entries(),
            ).map(
                ([
                    label,
                    values,
                ]) => ({
                    label,
                    values:
                        Object.fromEntries(
                            pivotColumns.map(
                                column => {
                                    const cell =
                                        values.get(
                                            column,
                                        )
                                        ?? {
                                            sum:
                                                0,
                                            count:
                                                0,
                                            unknown: false,
                                        };

                                    const value =
                                        config.aggregation
                                        ===
                                        'count'
                                            ? cell.count
                                            : cell.unknown ? null : config.aggregation
                                            ===
                                            'avg'
                                                ? (
                                                    cell.count
                                                    ===
                                                    0
                                                        ? 0
                                                        : cell.sum
                                                            / cell.count
                                                )
                                                : cell.sum;

                                    return [
                                        column,
                                        value,
                                    ];
                                },
                            ),
                        ),
                }),
            ),
    };
}
