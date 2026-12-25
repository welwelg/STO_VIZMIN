import { Badge } from '@/components/ui/badge';

export function DrBadge({ number }: { number: string | null }) {
    return number ? (
        <Badge variant="secondary">{number}</Badge>
    ) : (
        <Badge variant="outline">To follow</Badge>
    );
}
