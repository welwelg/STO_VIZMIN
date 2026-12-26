import { Badge } from '@/components/ui/badge';

/** Where an STO is. A split one can be in containers with other statuses. */
export function StoStatuses({ statuses }: { statuses: string[] }) {
    return (
        <div className="flex flex-wrap gap-1">
            {statuses.map((status) => (
                <Badge key={status} variant="outline">
                    {status}
                </Badge>
            ))}
        </div>
    );
}
