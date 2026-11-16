export type StockRow = {
    id: number;
    product_id: number;
    code: string;
    name: string;
    warehouse: string;
    quantity: string;
    min_stock: string;
    avg_cost: string;
    value: string;
    low: boolean;
};

export type KardexRow = {
    id: number;
    occurred_at: string;
    warehouse: string | null;
    type: string;
    type_label: string;
    quantity: string;
    unit_cost: string;
    balance_quantity: string;
    balance_avg_cost: string;
    source: string | null;
    notes: string | null;
    user: string | null;
};

export type AdjustmentKindOption = {
    value: string;
    label: string;
    reasons: { value: string; label: string }[];
};

export type AdjustmentRow = {
    id: number;
    code: string;
    kind: string;
    kind_label: string;
    reason: string;
    warehouse: string | null;
    status: 'borrador' | 'aprobado' | 'anulado';
    items_count: number;
    creator: string | null;
    created_at: string | null;
};

export type AdjustmentDetail = Omit<AdjustmentRow, 'items_count'> & {
    notes: string | null;
    approver: string | null;
    approved_at: string | null;
    items: {
        id: number;
        code: string | null;
        name: string | null;
        quantity: string;
        unit_cost: string | null;
        system_quantity: string | null;
        difference: string | null;
    }[];
};

export type TransferRow = {
    id: number;
    code: string;
    from: string | null;
    to: string | null;
    status: 'borrador' | 'enviada' | 'recibida' | 'anulada';
    items_count: number;
    creator: string | null;
    created_at: string | null;
};

export type TransferDetail = Omit<TransferRow, 'items_count'> & {
    notes: string | null;
    sent_at: string | null;
    received_at: string | null;
    items: {
        id: number;
        code: string | null;
        name: string | null;
        quantity: string;
        unit_cost: string | null;
    }[];
};

export type WarehouseRow = {
    id: number;
    name: string;
    establishment_id: number;
    establishment: string | null;
    is_default: boolean;
    is_active: boolean;
    products: number;
    value: string;
};
