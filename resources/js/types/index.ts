export interface Person {
    id: number;
    name: string;
    handle: string;
    title: string;
    color: string;
    on_leave?: boolean;
}

export interface SharedData {
    org: string;
    persona: Person | null;
    unread: number;
    team: Person[];
    ai: { off_reason: string | null; spent_today: number; daily_limit: number };
    flash: string | null;
    errors: Record<string, string>;
    [key: string]: unknown;
}

export type Priority = 'P1' | 'P2' | 'P3' | 'P4';

export interface TicketRow {
    key: string;
    title: string;
    summary: string | null;
    status: string;
    category: string | null;
    component: string | null;
    component_name: string | null;
    priority: Priority | null;
    tier: number;
    needs_human: boolean;
    assignee: Person | null;
    duplicate_of: string | null;
    due_at: string | null;
    created_at: string;
    source: string;
    own: boolean;
}

export interface Evidence {
    source: 'ticket' | 'change' | 'runbook' | 'health' | 'doc' | 'code' | 'error';
    ref: string;
    note: string;
    snippet?: { path: string; highlight: [number, number]; lines: { n: number; text: string }[] } | null;
    error?: { title: string; count: number; frame: { function: string; path: string; line: number } | null };
}

export interface Findings {
    status: string;
    likely_cause: string | null;
    evidence: Evidence[];
    steps: string[];
    confidence: number;
    needs_senior_review: boolean;
    unsupported_evidence: number;
    turns: number;
    note: string | null;
}

export interface Review {
    verdict: 'agree' | 'revise' | 'insufficient_evidence';
    likely_cause: string;
    steps: string[];
    confidence: number;
    priority: Priority;
    note_for_engineer: string;
    model: string;
}

export interface Candidate {
    engineer_id: number;
    name: string;
    handle: string;
    expertise: number;
    expertise_points: number;
    recent: number;
    experience_points: number;
    open_points: number;
    capacity: number;
    load_points: number;
    security_points: number;
    total: number;
    excluded: string | null;
}

export interface TicketDetail extends Omit<TicketRow, 'duplicate_of'> {
    body: string;
    title_for_ai: string;
    body_for_ai: string;
    showing_original: boolean;
    redactions: Record<string, number>;
    confidence: number | null;
    needs_human_reason: string | null;
    duplicate_of: { key: string; title: string } | null;
    duplicate_suggestion: { key: string; title: string } | null;
    reviewer: Person | null;
    assignment: { assignee_id: number | null; reviewer_id: number | null; rationale: string; flag: string | null; candidates: Candidate[] } | null;
    findings: Findings | null;
    review: Review | null;
    resolution: string | null;
    triaged_at: string | null;
    resolved_at: string | null;
}

export interface Step {
    sequence: number;
    stage: string;
    model: string | null;
    served_model: string | null;
    status: string;
    input_tokens: number;
    output_tokens: number;
    cache_read_tokens: number;
    cache_write_tokens: number;
    cost_usd: number;
    latency_ms: number;
    input: Record<string, unknown> | null;
    output: Record<string, unknown> | null;
    note: string | null;
    created_at: string | null;
}

export interface Run {
    id: number;
    mode: 'ai' | 'baseline';
    mode_reason: string | null;
    status: 'running' | 'done' | 'failed';
    tier_reached: number;
    cost_usd: number;
    latency_ms: number;
    started_at: string | null;
    finished_at: string | null;
    steps: Step[];
}

export interface TicketEvent {
    id: number;
    actor_type: 'ai' | 'human' | 'system';
    actor: string;
    actor_name: string;
    action: string;
    field: string | null;
    from: string | null;
    to: string | null;
    note: string | null;
    created_at: string | null;
}

export interface Option {
    key: string;
    name: string;
}
