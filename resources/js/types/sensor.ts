/** A sensor's crop, from its zone's or farm's current planting. */
export interface SensorCrop {
    name: string;
    variety: string | null;
}

export interface Sensor {
    id: number;
    name: string;
    uuid: string;
    type: string;
    device_id?: number;
    /** The sensor's farm is its device's farm (ADR-0008); `farm_id` is null while the device is unassigned. */
    device?: { id: number; name: string; status: string; farm_id: number | null } | null;
    /** The zone of its farm the sensor is in, when loaded; null when it is in none. */
    zone?: { id: number; name: string } | null;
    /** What the readings are about: the zone's current planting, otherwise the farm's (ADR-0010); null when none. */
    crop?: SensorCrop | null;
    lat: number;
    lon: number;
    last_reading_at?: string | null;
    last_reading?: string | number | null;
}
