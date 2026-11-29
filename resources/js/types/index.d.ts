import type { LucideIcon } from 'lucide-vue-next';
import type { Config } from 'ziggy-js';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    href: string;
    icon?: LucideIcon;
    isActive?: boolean;
    /** Short label shown next to the title, e.g. PROPOSED for features not built yet. */
    badge?: string;
}

/** One-time messages flashed by controllers, delivered as Inertia flash data (`HandleInertiaRequests`). */
export interface FlashMessages {
    success?: string;
    error?: string;
    info?: string;
}

/** All Inertia flash data: the toast messages, plus values a page reads once after a request. */
export interface FlashData extends FlashMessages {
    /** The crop a tenant just added (`CropController`), so the planting dialog can select it. */
    createdCrop?: { id: number; name: string };
}

export type AppPageProps<T extends Record<string, unknown> = Record<string, unknown>> = T & {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    ziggy: Config & { location: string };
    sidebarOpen: boolean;
    /** Battery percentage below which a device counts as low battery (`config/agronos.php`). */
    lowBatteryPercent: number;
    /** Backend enum cases with labels (`HandleInertiaRequests`). */
    enums: {
        deviceStatuses: EnumOption[];
        /** `diagnostic` types, such as battery, describe the device rather than the farm. */
        sensorTypes: (EnumOption & { unit: string; diagnostic: boolean })[];
    };
};

export interface EnumOption {
    value: string;
    label: string;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
}

export type BreadcrumbItemType = BreadcrumbItem;

export interface FarmSummary {
    id: number;
    name: string;
    location: string | null;
    size: number | null;
    center: { lng: number; lat: number } | null;
    /** Mirrors App\\Enums\\FarmHealth. */
    health: 'ok' | 'warning' | 'offline' | 'unknown';
    healthLabel: string;
    zones: number;
    sensors: number;
    devicesOnline: number;
    devicesTotal: number;
    openAlerts: number;
    moisture: number | null;
    temperature: number | null;
    /** Names of the distinct crops growing on the farm today, on the whole farm or its zones; empty when none. */
    crops: string[];
}

/** Page position and links of a server-paginated list, shaped by `Controller::paginationMeta()`. */
export interface Pagination {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_url: string | null;
    next_url: string | null;
}

/** A farm a device can be placed on, as App\Http\Controllers\DeviceController offers it. */
export interface FarmOption {
    id: number;
    name: string;
}

/** Shaped by App\Http\Resources\DeviceResource. */
export interface Device {
    id: number;
    name: string;
    uuid: string;
    type: string;
    status: 'registered' | 'online' | 'offline' | 'error';
    signal_strength: number | null;
    battery_level: number | null;
    last_seen_at: string | null;
    /** The farm the device is on, null while it is unassigned; present when the farm was loaded. */
    farm?: FarmOption | null;
}

/** Shaped by App\Http\Controllers\GatewayController; the password is passed separately on the detail page. */
export interface Gateway {
    id: number;
    name: string;
    mqtt_username: string;
    created_at: string;
}

/** Shaped by App\Http\Resources\DeviceDetailResource. */
export interface DeviceDetail extends Device {
    created_at: string;
    lora_frame_counter: number | null;
    mqtt_username: string | null;
    mqtt_password: string | null;
}
