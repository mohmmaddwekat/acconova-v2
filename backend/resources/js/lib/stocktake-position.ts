type Account = { code: string; amount: number };
type PositionBalances = {
    customers: { total: number };
    suppliers: { total: number };
    assets: Account[];
    liabilities: Account[];
};

export function stocktakeBalances(position: PositionBalances) {
    const account = (rows: Account[], code: string) => rows.find(row => row.code === code)?.amount ?? 0;
    const customers = position.customers.total;
    const suppliers = position.suppliers.total;
    const ledgerCustomers = account(position.assets, '1100');
    const ledgerSuppliers = account(position.liabilities, '2000');
    return {
        netTrade: (Math.round(customers * 100) - Math.round(suppliers * 100)) / 100,
        ledgerCustomers,
        ledgerSuppliers,
        ledgerStock: account(position.assets, '1200'),
        customerDifference: Math.round((ledgerCustomers - customers) * 100) / 100,
        supplierDifference: Math.round((ledgerSuppliers - suppliers) * 100) / 100,
    };
}
