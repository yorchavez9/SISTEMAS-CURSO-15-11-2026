export type ReadinessStep = {
    key: string;
    label: string;
    done: boolean;
    detail: string;
};

export type IntegrationInfo = {
    webhook?: import('@/components/configuration/webhook-card').WebhookInfo;
    base_url: string;
    api_key_last4: string;
    has_secret: boolean;
    status:
        | 'sin_validar'
        | 'conectada'
        | 'credenciales_invalidas'
        | 'error_conexion';
    status_label: string;
    last_validated_at: string | null;
    last_error_message: string | null;
    credential_version: number;
};

export type ConnectionLog = {
    id: number;
    kind: string;
    result: string;
    http_status: number | null;
    duration_ms: number | null;
    message: string | null;
    created_at: string | null;
};

export type ConnectionTestResult = {
    api: boolean;
    credentials: boolean;
    sunat: Record<string, unknown> | null;
    message: string;
};

export type CompanyProfile = {
    ruc: string;
    business_name: string;
    trade_name: string | null;
    fiscal_address: string | null;
    ubigeo: string | null;
    department: string | null;
    province: string | null;
    district: string | null;
    phones: string[];
    emails: string[];
    thanks_message: string | null;
    api_synced_at: string | null;
};

export type CompanyTaxSettings = {
    tax_regime: string;
    tax_regime_label: string;
    nrus_category: string | null;
    igv_rate: string;
    igv_rate_override: string | null;
    sunat_environment: string;
};

export type EstablishmentRow = {
    id: number;
    api_id: number | null;
    cod_local: string;
    name: string;
    address: string;
    ubigeo: string | null;
    phone: string | null;
    email: string | null;
    is_main: boolean;
    is_default: boolean;
    is_active: boolean;
    series_count: number;
    synced_at: string | null;
};

export type SeriesRow = {
    id: number;
    api_id: number | null;
    document_type: string;
    document_type_label: string;
    sunat_code: string;
    series: string;
    last_number: number;
    is_default: boolean;
    is_active: boolean;
    establishment: { id: number; cod_local: string; name: string } | null;
};

export type SeriesTypeOption = {
    value: string;
    label: string;
    example: string;
};

export type CertificateRow = {
    id: number;
    original_filename: string;
    uploaded_at: string;
    uploaded_by: string | null;
    valid_until: string | null;
    status: string;
    api_message: string | null;
};

export type SyncLogRow = {
    id: number;
    scope: string;
    status: string;
    summary: Record<string, number>;
    user: string | null;
    created_at: string | null;
    applied_at: string | null;
};

export type SyncChange = {
    id: number;
    entity: 'company' | 'establishment' | 'series';
    label: string;
    action: 'importar' | 'actualizar' | 'desactivar';
    local_values: Record<string, unknown>;
    remote_values: Record<string, unknown>;
    status: 'pendiente' | 'aplicado' | 'omitido';
};

export type SyncDetail = {
    id: number;
    scope: string;
    status: string;
    changes: SyncChange[];
};
