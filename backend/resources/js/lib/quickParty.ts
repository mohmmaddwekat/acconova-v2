import { requestConfirmation } from '@/lib/confirmation';
import { itemKey, similarItem } from '@/components/data/PettyItemPicker';
import { apiRequest } from '@/lib/http';
import { emitDataChanged } from '@/lib/live';

export type QuickParty = { id: number; name: string; roles: string[] };

type Role = 'customer' | 'supplier';

const roleName = (role: string, ar: boolean): string => (role === 'customer' ? (ar ? 'عميل' : 'customer') : role === 'supplier' ? (ar ? 'مورد' : 'supplier') : role);

async function addRole(party: QuickParty, role: Role): Promise<QuickParty> {
    const roles = Array.from(new Set([...party.roles, role]));

    await apiRequest('/api/parties/' + String(party.id), { method: 'PATCH', body: JSON.stringify({ roles }) });
    emitDataChanged();

    return { ...party, roles };
}

async function create(name: string, role: Role): Promise<QuickParty> {
    const response = await apiRequest<{ data: { id: number; name?: string; company_name?: string | null } }>('/api/parties', {
        method: 'POST',
        body: JSON.stringify({ type: 'company', company_name: name, roles: [role] }),
    });

    emitDataChanged();

    return { id: response.data.id, name: response.data.company_name || response.data.name || name, roles: [role] };
}

/**
 * Called when the name typed in a customer or supplier picker is not in its list. The same person may already
 * exist under the other role (a supplier who now buys from us, or the reverse): then the existing party gets the
 * missing role and becomes a customer and supplier at once, instead of a second party with the same name.
 * A name that only looks like an existing one asks first. Resolves to null when the user backs out.
 */
export async function quickCreateParty(name: string, role: Role, allParties: QuickParty[], ar: boolean): Promise<QuickParty | null> {
    const typed = name.trim();

    if (typed === '') {
        return null;
    }

    const key = itemKey(typed);
    const exact = allParties.find((party) => itemKey(party.name) === key);
    const nearName = exact ? null : similarItem(typed, allParties.map((party) => party.name));
    const match = exact ?? (nearName ? allParties.find((party) => party.name === nearName) : undefined);

    if (match) {
        const has = match.roles.includes(role);
        const existingAs = match.roles.map((value) => roleName(value, ar)).join(ar ? ' و' : ' & ');
        const question = has
            ? (ar ? 'هل تقصد «' + match.name + '» الموجود؟' : 'Do you mean the existing "' + match.name + '"?')
            : (ar
                ? '«' + match.name + '» مسجّل عندك كـ ' + existingAs + '. هل هو نفس الشخص؟\nموافق = يُستخدم ويصبح ' + roleName(role, ar) + ' أيضاً (عميل ومورد في نفس الوقت).'
                : '"' + match.name + '" is already saved as ' + existingAs + '. Is it the same person?\nOK = use it and make it a ' + roleName(role, ar) + ' too (customer and supplier at once).');

        const decision = await requestConfirmation(question);
        if (decision === null) return null;
        if (decision) {
            return has ? match : addRole(match, role);
        }

        if (! (await requestConfirmation(ar ? 'إنشاء ' + roleName(role, ar) + ' جديد مختلف باسم «' + typed + '»؟' : 'Create a separate new ' + roleName(role, ar) + ' named "' + typed + '"?'))) {
            return null;
        }
    }

    return create(typed, role);
}
