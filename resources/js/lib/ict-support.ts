export function formatDateTime(value: string | null | undefined): string {
    if (!value) {
        return 'Not available';
    }

    const parsed = new Date(value);

    if (Number.isNaN(parsed.getTime())) {
        return 'Not available';
    }

    return parsed.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}

export function formatDateShort(value: string | null | undefined): string {
    if (!value) {
        return 'Not specified';
    }

    const parsed = new Date(value);

    if (Number.isNaN(parsed.getTime())) {
        return 'Not specified';
    }

    return parsed.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

export function formatFileSize(bytes: number): string {
    if (bytes <= 0) {
        return '0 KB';
    }

    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export function formatStatusLabel(status: string): string {
    return status
        .split('_')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
}

export function formatChannelLabel(channel: string): string {
    switch (channel) {
        case 'portal':
            return 'Web Portal';
        case 'phone':
            return 'Phone';
        case 'email':
            return 'E-mail';
        case 'walk_in':
            return 'In Person / Walk-In';
        default:
            return channel;
    }
}
