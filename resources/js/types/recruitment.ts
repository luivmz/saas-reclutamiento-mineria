export type Tone =
    | 'neutral'
    | 'info'
    | 'primary'
    | 'success'
    | 'warning'
    | 'danger';

export type Presented<V extends string = string> = {
    value: V;
    label: string;
    tone: Tone;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginated<T> = {
    data: T[];
    meta: {
        current_page: number;
        from: number | null;
        last_page: number;
        links: PaginationLink[];
        per_page: number;
        to: number | null;
        total: number;
    };
};

export type JobRequest = {
    id: number;
    code: string;
    position_title: string;
    area: string;
    headcount: number;
    contract_type: Presented;
    justification: string;
    required_by: string | null;
    status: Presented;
    observation: string | null;
    decision_comment: string | null;
    submitted_at: string | null;
    validated_at: string | null;
    decided_at: string | null;
    created_at: string;
    requester?: { id: number; name: string };
    vacancy?: { id: number; code: string; status: Presented } | null;
};

export type StatusHistoryEntry = {
    id: number;
    from: Presented | null;
    to: Presented;
    author: string;
    comment: string | null;
    created_at: string;
};

export type Criterion = {
    id: number;
    name: string;
    stage: Presented;
    weight: number;
    min_score: number;
    max_score: number;
};

export type JobProfile = {
    education: string;
    experience: string;
    functions: string;
    competencies: string;
};

export type CandidateProfileData = {
    phone: string | null;
    city: string | null;
    education_level: Presented | null;
    professional_title: string | null;
    years_of_experience: number | null;
    summary: string | null;
};

export type DocumentSummary = {
    id: number;
    original_name: string;
    size_bytes: number;
    uploaded_at: string;
    download_url: string;
};

export type JobApplication = {
    id: number;
    code: string;
    status: Presented;
    /** Fase 2B: flujo heredado o flujo minero. */
    flow: Presented<'heredado' | 'minero'>;
    applied_at: string;
    stage_changed_at: string | null;
    vacancy?: {
        id: number;
        code: string;
        title: string;
        status: Presented;
        organization: string | null;
    };
    candidate?: {
        id: number;
        name: string;
        email: string;
        profile: CandidateProfileData | null;
    };
    cv?: DocumentSummary | null;
};

export type AssessmentAssignment = {
    key: string;
    id: number;
    kind: Presented;
    title: string;
    candidate: string;
    vacancy: string;
    scheduled_at: string;
    modality: string;
    location: string;
    status: Presented;
    url: string;
};

export type AssessmentSummary = {
    id: number;
    kind: Presented;
    title: string;
    status: Presented;
    scheduled_at: string;
    duration_minutes: number | null;
    modality: Presented;
    location: string;
    instructions: string | null;
    observations: string | null;
    outcome: Presented | null;
    completed_at: string | null;
    evaluator?: string;
    results?: {
        criterion: string;
        score: number;
        max_score: number;
        comment: string | null;
    }[];
};

export type AppNotification = {
    id: string;
    kind: string | null;
    title: string;
    message: string;
    url: string | null;
    read_at: string | null;
    created_at: string;
};

export type Vacancy = {
    id: number;
    code: string;
    title: string;
    /** Fase 2B (R-05, R-07): área de la vacante (en las heredadas, la de su requerimiento). */
    area: string | null;
    /** Fase 2B: creada directamente por RR. HH. (versión minera), sin requerimiento. */
    is_direct: boolean;
    summary: string;
    location: string;
    contract_type: Presented;
    positions: number;
    opens_at: string | null;
    closes_at: string | null;
    /** GAP-01: plazo objetivo de cierre del proceso. */
    target_completion_at: string | null;
    status: Presented;
    published_at: string | null;
    closed_at: string | null;
    /** Fase 2B (R-06): cierre de la recepción de postulaciones. */
    reception_closed_at: string | null;
    closure_type: Presented | null;
    closure_notes: string | null;
    accepts_applications: boolean;
    /** Publicada, pero con la fecha de cierre de postulaciones ya pasada (regla del servidor). */
    application_deadline_passed: boolean;
    organization?: { id: number; name: string };
    job_request?: {
        id: number;
        code: string;
        area: string;
        headcount: number;
    };
    profile?: JobProfile | null;
    criteria?: Criterion[];
    applications_count?: number;
    /** Lote funcional (R-18): criterios mínimos de filtro de la convocatoria. */
    filter?: VacancyFilter;
};

/** Lo que exige cualquier postulación, tomado de las reglas de validación del servidor. */
export type ApplicationRequirements = {
    perfil: string[];
    cv: { formato: string; max_kb: number };
};

/** Convocatoria a la que se volverá tras entrar o registrarse. */
export type ChosenVacancy = { id: number; title: string };

/** Búsqueda y filtros del listado público, ya validados por el servidor. */
export type JobCriteria = {
    q: string;
    organizacion: number | null;
    ubicacion: string | null;
    contrato: string | null;
    /** Fase 2B (R-07). */
    area: string | null;
};

/** Opciones de los filtros: solo valores presentes en convocatorias publicadas. */
export type JobFilterOptions = {
    organizaciones: { value: string; label: string }[];
    ubicaciones: { value: string; label: string }[];
    contratos: { value: string; label: string }[];
    /** Fase 2B (R-07). */
    areas: { value: string; label: string }[];
};

/** Fase 2B (R-20, R-21): evaluación inicial y decisión de preselección del flujo minero. */
export type MiningFlowState = {
    criteria: {
        id: number;
        name: string;
        min_score: number;
        max_score: number;
    }[];
    evaluation: {
        evaluator: string;
        completed_at: string;
        observations: string | null;
        scores: {
            criterion: string;
            score: number;
            max_score: number;
            comment: string | null;
        }[];
    } | null;
    decision: {
        status: Presented;
        author: string;
        justification: string | null;
        created_at: string;
    } | null;
    decisionOptions: Presented[];
    can: { start: boolean; record: boolean; decide: boolean };
};

/** Lote funcional (R-18): criterios mínimos de filtro de una vacante. */
export type VacancyFilter = {
    criteria: {
        education_min: string | null;
        experience_min_years: number | null;
        required_documents: string[];
    } | null;
    description: string[];
    required_documents: Presented[];
    version: number;
};

/** Lote funcional (R-18, R-19): explicación de un criterio del filtro. */
export type ScreeningDetail = {
    key: string;
    label: string;
    expected: string;
    actual: string;
    outcome: 'cumple' | 'no_cumple' | 'sin_informacion';
};

/** Lote funcional (R-18, R-19): filtro de una postulación, solo para RR. HH. */
export type ScreeningState = {
    criteria: string[];
    current: {
        id: number;
        result: Presented;
        computed: Presented;
        reviewed: boolean;
        details: ScreeningDetail[];
        criteria_version: number;
        origin: string;
        computed_by: string | null;
        created_at: string;
    } | null;
    history: {
        kind: 'resultado' | 'revision';
        id: string;
        result: Presented;
        previous?: Presented;
        detail: string;
        by: string | null;
        created_at: string;
    }[];
    reviewOptions: Presented[];
    can: { recalculate: boolean; review: boolean };
};

/** Lote funcional (R-15, R-16): documento adjunto a una postulación. */
export type ApplicationDocumentItem = {
    id: number;
    type: Presented;
    name: string;
    size_kb: number;
    created_at: string;
    download_url: string;
};
