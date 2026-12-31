import type { ProjectBillingType, ProjectStatus } from '../../../types/domain/project'

export const PROJECT_BILLING_TYPES: ProjectBillingType[] = ['hourly', 'fixed', 'retainer']

export const PROJECT_STATUSES: ProjectStatus[] = ['active', 'on_hold', 'completed']

export interface ProjectStagePreset {
  name: string
  description: string | null
  duration_days: number
}

/**
 * Typical stages for each kind of project, filled in when a type is picked on
 * the create form. They are only a starting point: every stage can still be
 * renamed, re-timed, moved or removed on the project itself. The keys match
 * the agreement starter templates, and `custom` starts empty.
 */
export const PROJECT_TYPES = [
  'website_development',
  'logo_design',
  'brand_identity',
  'event_identity',
  'multiple_deliverables',
  'full_work',
  'custom',
] as const

export type ProjectType = (typeof PROJECT_TYPES)[number]

export const PROJECT_TYPE_STAGES: Record<ProjectType, ProjectStagePreset[]> = {
  website_development: [
    { name: 'Discovery & Requirements', description: 'Goals, sitemap, features and content plan.', duration_days: 3 },
    { name: 'Design', description: 'Wireframes and visual design for key pages.', duration_days: 7 },
    { name: 'Development', description: 'Theme build, plugins and core functionality.', duration_days: 14 },
    { name: 'Content & Integrations', description: 'Content entry, payments, delivery and other integrations.', duration_days: 5 },
    { name: 'Testing & Revisions', description: 'Quality checks and up to 2 rounds of revisions.', duration_days: 4 },
    { name: 'Launch & Handover', description: 'Go live, final checks and handover.', duration_days: 2 },
  ],
  logo_design: [
    { name: 'Brief & Research', description: 'Understand the business, audience and competitors.', duration_days: 2 },
    { name: 'Concepts', description: 'Initial logo directions presented for feedback.', duration_days: 5 },
    { name: 'Revisions', description: 'Up to 2 rounds of revisions on the chosen concept.', duration_days: 4 },
    { name: 'Final Files & Handover', description: 'Final logo files in all formats.', duration_days: 2 },
  ],
  brand_identity: [
    { name: 'Discovery & Research', description: 'Brand workshop, audience and market research.', duration_days: 4 },
    { name: 'Strategy & Moodboard', description: 'Positioning, tone and visual direction.', duration_days: 5 },
    { name: 'Logo & Identity Design', description: 'Logo, colours, typography and brand elements.', duration_days: 10 },
    { name: 'Brand Guidelines', description: 'Guidelines document and usage rules.', duration_days: 5 },
    { name: 'Revisions', description: 'Up to 2 rounds of revisions.', duration_days: 4 },
    { name: 'Final Delivery', description: 'Final files, guidelines and handover.', duration_days: 2 },
  ],
  event_identity: [
    { name: 'Brief & Theme', description: 'Event details, audience and theme.', duration_days: 2 },
    { name: 'Concept', description: 'Visual concept and key artwork.', duration_days: 5 },
    { name: 'Collateral Design', description: 'Invites, signage, social posts and print items.', duration_days: 7 },
    { name: 'Revisions', description: 'Up to 2 rounds of revisions.', duration_days: 3 },
    { name: 'Final Files', description: 'Print-ready and digital files.', duration_days: 2 },
  ],
  multiple_deliverables: [
    { name: 'Planning & Brief', description: 'Scope, deliverables list and schedule.', duration_days: 2 },
    { name: 'Production', description: 'Work on each deliverable.', duration_days: 10 },
    { name: 'Review & Revisions', description: 'Up to 2 rounds of revisions per deliverable.', duration_days: 5 },
    { name: 'Final Delivery', description: 'All final files handed over.', duration_days: 2 },
  ],
  full_work: [
    { name: 'Discovery', description: 'Requirements, goals and planning.', duration_days: 3 },
    { name: 'Design', description: 'Concepts and approved designs.', duration_days: 10 },
    { name: 'Build', description: 'Production and implementation.', duration_days: 15 },
    { name: 'Review & Revisions', description: 'Up to 2 rounds of revisions.', duration_days: 5 },
    { name: 'Launch & Handover', description: 'Delivery, launch and handover.', duration_days: 3 },
  ],
  custom: [],
}
