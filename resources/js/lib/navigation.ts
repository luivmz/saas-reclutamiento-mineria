import {
    Bell,
    Briefcase,
    ChartColumnBig,
    ClipboardCheck,
    ClipboardList,
    FilePlus2,
    FileUser,
    Globe,
    LayoutGrid,
    Send,
    ShieldCheck,
    UsersRound,
} from 'lucide-react';
import UserAdministrationController from '@/actions/App/Http/Controllers/Administration/UserAdministrationController';
import AuditLogController from '@/actions/App/Http/Controllers/Audit/AuditLogController';
import AssessmentAssignmentController from '@/actions/App/Http/Controllers/Assessments/AssessmentAssignmentController';
import CandidateApplicationController from '@/actions/App/Http/Controllers/Candidates/CandidateApplicationController';
import CandidateProfileController from '@/actions/App/Http/Controllers/Candidates/CandidateProfileController';
import JobRequestController from '@/actions/App/Http/Controllers/JobRequests/JobRequestController';
import NotificationController from '@/actions/App/Http/Controllers/NotificationController';
import RecruitmentReportController from '@/actions/App/Http/Controllers/Reports/RecruitmentReportController';
import VacancyController from '@/actions/App/Http/Controllers/Vacancies/VacancyController';
import { dashboard } from '@/routes';
import { index as jobsIndex } from '@/routes/jobs';
import type { NavGroup, RoleValue } from '@/types';

// RF-28 (candidato): mismo acceso que la Policy, RR. HH. y Aprobador.
const reports = {
    title: 'Reportes',
    href: RecruitmentReportController(),
    icon: ChartColumnBig,
    cy: 'reports',
    description:
        'Indicadores del proceso: postulaciones, preselección y tiempos.',
};

const portal: NavGroup = {
    label: 'Portal',
    items: [
        {
            title: 'Convocatorias publicadas',
            href: jobsIndex(),
            icon: Globe,
            cy: 'jobs',
            description: 'Vacantes publicadas visibles para los postulantes.',
        },
    ],
};

function general(unread: number): NavGroup {
    return {
        label: 'General',
        items: [
            {
                title: 'Panel',
                href: dashboard(),
                icon: LayoutGrid,
                cy: 'dashboard',
                description: 'Resumen de su actividad.',
            },
            {
                title: 'Notificaciones',
                href: NotificationController.index(),
                icon: Bell,
                cy: 'notifications',
                badge: unread,
                description: 'Avisos del proceso de reclutamiento.',
            },
        ],
    };
}

/** Roles del software heredado que no operan en la versión minera (Fase 2B). */
export const legacyRoles: RoleValue[] = [
    'solicitante',
    'aprobador',
    'evaluador',
];

export function navigationFor(
    role: RoleValue | null | undefined,
    unread = 0,
    mining = false,
): NavGroup[] {
    // Fase 2B: en la versión minera operan administrador, RR. HH. y postulante.
    // Los roles heredados conservan su cuenta, pero no tienen funciones: el
    // servidor les responde 403 fuera del panel, el perfil y los avisos.
    if (mining && role && legacyRoles.includes(role)) {
        return [general(unread), portal];
    }

    if (mining && role === 'rrhh') {
        return [
            general(unread),
            {
                label: 'Reclutamiento',
                items: [
                    {
                        title: 'Vacantes y postulaciones',
                        href: VacancyController.index(),
                        icon: Briefcase,
                        cy: 'vacancies',
                        description:
                            'Cree, publique y cierre vacantes; registre la evaluación inicial y decida la preselección.',
                        rf: ['R-05', 'R-06', 'R-07', 'R-20', 'R-21'],
                    },
                    reports,
                ],
            },
            portal,
        ];
    }

    switch (role) {
        // Fase 2A: el administrador gestiona las cuentas internas de su
        // organización y nada del reclutamiento (mínimo privilegio).
        case 'administrador':
            return [
                general(unread),
                {
                    label: 'Administración',
                    items: [
                        {
                            title: 'Usuarios',
                            href: UserAdministrationController.index(),
                            icon: UsersRound,
                            cy: 'admin-users',
                            description:
                                'Cuentas internas de su organización: altas, datos, roles y desactivación.',
                            rf: ['R-09', 'R-10'],
                        },
                    ],
                },
                portal,
            ];
        case 'solicitante':
            return [
                general(unread),
                {
                    label: 'Requerimientos',
                    items: [
                        {
                            title: 'Mis requerimientos',
                            href: JobRequestController.index(),
                            icon: ClipboardList,
                            cy: 'job-requests',
                            description:
                                'Consulte el estado y el historial de sus requerimientos.',
                        },
                        {
                            title: 'Nuevo requerimiento',
                            href: JobRequestController.create(),
                            icon: FilePlus2,
                            cy: 'new-job-request',
                            description:
                                'Registre una necesidad de personal (RF-01).',
                        },
                    ],
                },
                portal,
            ];
        case 'rrhh':
            return [
                general(unread),
                {
                    label: 'Reclutamiento',
                    items: [
                        {
                            title: 'Requerimientos',
                            href: JobRequestController.index(),
                            icon: ClipboardList,
                            cy: 'job-requests',
                            description:
                                'Valide u observe los requerimientos enviados (RF-02).',
                        },
                        {
                            title: 'Vacantes y postulaciones',
                            href: VacancyController.index(),
                            icon: Briefcase,
                            cy: 'vacancies',
                            description:
                                'Configure y publique vacantes y revise sus postulaciones (RF-05 a RF-15).',
                        },
                        reports,
                    ],
                },
                portal,
            ];
        case 'aprobador':
            return [
                general(unread),
                {
                    label: 'Dirección',
                    items: [
                        {
                            title: 'Requerimientos',
                            href: JobRequestController.index(),
                            icon: ClipboardList,
                            cy: 'job-requests',
                            description:
                                'Apruebe o rechace requerimientos validados (RF-03).',
                        },
                        {
                            title: 'Vacantes',
                            href: VacancyController.index(),
                            icon: Briefcase,
                            cy: 'vacancies',
                            description:
                                'Consulte las vacantes y los procesos en curso.',
                        },
                        {
                            title: 'Auditoría',
                            href: AuditLogController.index(),
                            icon: ShieldCheck,
                            cy: 'audit',
                            description:
                                'Consulte el registro de acciones críticas de su organización (RF-27).',
                        },
                        reports,
                    ],
                },
                portal,
            ];
        case 'evaluador':
            return [
                general(unread),
                {
                    label: 'Evaluación',
                    items: [
                        {
                            title: 'Mis evaluaciones',
                            href: AssessmentAssignmentController(),
                            icon: ClipboardCheck,
                            cy: 'assessments',
                            description:
                                'Registre puntajes y observaciones de las sesiones asignadas (RF-19).',
                        },
                    ],
                },
                portal,
            ];
        case 'postulante':
            return [
                general(unread),
                {
                    label: 'Mi postulación',
                    items: [
                        {
                            title: 'Mi perfil y CV',
                            href: CandidateProfileController.edit(),
                            icon: FileUser,
                            cy: 'candidate-profile',
                            description:
                                'Complete su perfil y cargue su CV para poder postular.',
                            rf: ['RF-09'],
                        },
                        {
                            title: 'Mis postulaciones',
                            href: CandidateApplicationController.index(),
                            icon: Send,
                            cy: 'my-applications',
                            description:
                                'Siga la etapa en que está cada postulación.',
                            rf: ['RF-11', 'RF-15'],
                        },
                    ],
                },
                portal,
            ];
        default:
            return [portal];
    }
}
