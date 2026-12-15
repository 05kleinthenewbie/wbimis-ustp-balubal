import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}

const LEGACY_FACILITY_TYPE_LABELS: Record<string, string> = {
    computer_lab: 'Computer Laboratory',
    av_room: 'Audio-Visual Room',
    audio_visual_room: 'Audio-Visual Room',
    conference_room: 'Conference Room',
    office: 'Office',
    classroom: 'Classroom',
};

export function formatFacilityType(
    facilityType: string | null | undefined,
): string {
    const trimmed = facilityType?.trim() ?? '';

    if (!trimmed) {
        return '—';
    }

    const legacyLabel = LEGACY_FACILITY_TYPE_LABELS[trimmed.toLowerCase()];

    if (legacyLabel) {
        return legacyLabel;
    }

    if (/^[a-z0-9]+(?:_[a-z0-9]+)+$/.test(trimmed)) {
        return trimmed
            .split('_')
            .filter(Boolean)
            .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
            .join(' ');
    }

    return trimmed;
}
