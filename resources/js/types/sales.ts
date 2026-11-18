import type { Affectation } from '@/lib/sale-calculator';

export type DocumentKind = 'factura' | 'boleta' | 'nota_venta';
export type PaymentStatusValue = 'pagada' | 'parcial' | 'pendiente';
export type SaleStatusValue = 'completada' | 'anulada';

export type PosCustomer = {
    id: number;
    name: string;
    document_type: string;
    document_label: string;
    document_number: string;
    price_list_id: number | null;
    is_final_consumer: boolean;
};

export type PosProduct = {
    id: number;
    code: string;
    name: string;
    unit: string;
    sale_price: string;
    price: string;
    min_price: string | null;
    igv_affectation: Affectation;
    icbper: boolean;
    tracks_stock: boolean;
    stock: string | null;
    /** URL de la imagen principal; null si el producto no tiene. */
    image?: string | null;
};

export type PosPaymentMethod = {
    id: number;
    name: string;
    kind: string;
    gives_change: boolean;
    requires_reference: boolean;
};

export type PosSettings = {
    igv_rate: string;
    icbper_amount: string;
    boleta_threshold: string;
    tax_regime: string;
    currency: string;
    ivap_rate: string;
    default_document_kind: DocumentKind;
    require_cash_session: boolean;
    /** El cajero elige el envío a SUNAT al cobrar. */
    send_mode_choice: boolean;
    /** Envío propuesto por tipo (el configurado en la empresa). */
    default_send_mode: { factura: SendMode; boleta: SendMode };
    allow_credit: boolean;
    max_installments: number;
    installment_interval_days: number;
    quick_cash_amounts: string[];
};

export type SendMode = 'automatico' | 'manual' | 'resumen';

export type SaleFlash = {
    id: number;
    code: string;
    document_kind: string;
    total: string;
    paid: string;
    balance: string;
    change: string;
    idempotency_key: string;
    /** Comprobante electrónico (null en notas de venta o sin facturación). */
    document: DocumentStatus | null;
};

export type DocumentStatus = {
    id: number;
    number: string | null;
    type: string;
    status: string;
    status_label: string;
    tone: 'success' | 'warning' | 'danger';
    final: boolean;
    message: string | null;
    files: { pdf: boolean; xml: boolean; cdr: boolean };
    pdf_formats: Record<string, string>;
    default_pdf_format: string;
};

export type SaleRow = {
    id: number;
    code: string;
    issued_at: string;
    document_kind: DocumentKind;
    document_kind_label: string;
    customer: string | null;
    customer_document: string | null;
    seller: string | null;
    payment_condition: string;
    total: string;
    balance: string;
    status: SaleStatusValue;
    payment_status: PaymentStatusValue;
    document_status: string;
};

export type SaleDetail = {
    id: number;
    code: string;
    issued_at: string;
    document_kind: DocumentKind;
    document_kind_label: string;
    document_status: string;
    document_status_label: string;
    payment_condition: string;
    payment_condition_label: string;
    status: SaleStatusValue;
    payment_status: PaymentStatusValue;
    currency: string;
    igv_rate: string;
    customer: {
        id: number | null;
        name: string | null;
        document: string | null;
    };
    seller: string | null;
    establishment: string | null;
    warehouse: string | null;
    totals: {
        op_gravadas: string;
        op_exoneradas: string;
        op_inafectas: string;
        op_exportacion: string;
        total_discount: string;
        global_discount: string;
        igv: string;
        icbper: string;
        total: string;
        paid: string;
        balance: string;
    };
    notes: string | null;
    voided_at: string | null;
    void_reason: string | null;
    items: {
        id: number;
        line: number;
        code: string;
        description: string;
        unit: string;
        quantity: string;
        unit_price: string;
        discount: string;
        base: string;
        igv: string;
        icbper: string;
        total: string;
        igv_affectation: string;
    }[];
    installments: {
        number: number;
        due_date: string;
        amount: string;
        paid: string;
        status: string;
    }[];
    payments: {
        id: number;
        method: string | null;
        amount: string;
        received: string | null;
        change: string | null;
        reference: string | null;
        paid_at: string;
        user: string | null;
        status: string;
    }[];
};

export type CashSessionRow = {
    id: number;
    code: string;
    register: string | null;
    opener: string | null;
    opened_at: string;
    closed_at: string | null;
    opening_amount: string;
    expected_cash: string | null;
    counted_cash: string | null;
    difference: string | null;
    status: 'abierta' | 'cerrada';
};

export type CashSummary = {
    by_method: { method: string; affects_cash: boolean; total: string }[];
    by_type: { type: string; label: string; total: string }[];
    expected_cash: string;
};

export type CashSessionDetail = {
    id: number;
    code: string;
    register: string | null;
    establishment: string | null;
    opener: string | null;
    opened_at: string;
    opening_amount: string;
    closer: string | null;
    closed_at: string | null;
    expected_cash: string | null;
    counted_cash: string | null;
    difference: string | null;
    difference_reason: string | null;
    notes: string | null;
    status: 'abierta' | 'cerrada';
    counts: {
        stage: string;
        denomination: string;
        quantity: number;
        subtotal: string;
    }[];
};

export type CashMovementRow = {
    id: number;
    type: string;
    type_label: string;
    method: string | null;
    amount: string;
    concept: string;
    user: string | null;
    created_at: string | null;
    sale_id: number | null;
};

export type CashRegisterRow = {
    id: number;
    name: string;
    establishment_id: number;
    establishment: string | null;
    is_active: boolean;
    open_by: string | null;
};
