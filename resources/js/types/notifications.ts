/** The latest save of one container by someone else. */
export type TripNotification = {
    shipmentId: number;
    /** The CV No., or the trip number without one. */
    title: string;
    changes: string[];
    /** Null when it is not known who did it. */
    user: string | null;
    /** Such as "5 minutes ago". */
    time: string;
    isNew: boolean;
};

export type NotificationList = {
    /** The number of containers with something new. */
    unread: number;
    /** The newest step in the list, or 0 when it is empty. */
    latestId: number;
    items: TripNotification[];
};
