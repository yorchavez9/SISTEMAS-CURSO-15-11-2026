export type Option = { id: number; label: string };

export type ProductRow = {
    id: number;
    code: string;
    name: string;
    type: 'bien' | 'servicio';
    category: string | null;
    unit: string;
    igv_affectation: string;
    sale_price: string;
    is_active: boolean;
    image: string | null;
};

export type ProductForm = {
    id: number;
    code: string;
    name: string;
    description: string | null;
    type: 'bien' | 'servicio';
    category_id: number | null;
    unit_id: number;
    sunat_product_code: string | null;
    igv_affectation: string;
    icbper_applies: boolean;
    purchase_price: string;
    sale_price: string;
    min_price: string | null;
    tracks_stock: boolean;
    is_active: boolean;
    barcodes: string[];
    prices: { price_list_id: number; price: string }[];
    images: { id: number; url: string; is_primary: boolean }[];
};

export type UnitOption = { id: number; label: string; is_service: boolean };

export type CategoryNode = {
    id: number;
    name: string;
    is_active: boolean;
    products_count: number;
    parent_id?: number | null;
    children?: CategoryNode[];
};

export type PriceListRow = {
    id: number;
    name: string;
    is_active: boolean;
    products_count: number;
    customers_count: number;
};

export type DocumentTypeOption = {
    value: string;
    label: string;
    short: string;
    lookup: boolean;
};

export type CustomerRow = {
    id: number;
    document_type: string;
    document_label: string;
    document_number: string;
    name: string;
    trade_name: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    is_active: boolean;
    verified: boolean;
    is_final_consumer: boolean;
};

export type CustomerAddressForm = {
    address: string;
    ubigeo: string | null;
    is_fiscal: boolean;
};

export type CustomerForm = {
    id: number;
    document_type: string;
    document_number: string;
    name: string;
    trade_name: string | null;
    email: string | null;
    phone: string | null;
    price_list_id: number | null;
    credit_limit: string | null;
    credit_days: number | null;
    taxpayer_status: string | null;
    taxpayer_condition: string | null;
    verified_at: string | null;
    is_final_consumer: boolean;
    addresses: CustomerAddressForm[];
};

export type LookupResult = {
    found: boolean;
    data: {
        document_type: string;
        document_number: string;
        name: string;
        trade_name: string | null;
        address: string | null;
        ubigeo: string | null;
        status: string | null;
        condition: string | null;
    } | null;
    warnings: string[];
    existing: { id: number; name: string } | null;
};
