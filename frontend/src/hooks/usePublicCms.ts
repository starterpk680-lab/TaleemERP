import { useQuery } from '@tanstack/react-query';
import { apiClient } from '../api/client';
import {
  DEFAULT_PUBLIC_PLANS,
  DEFAULT_TESTIMONIALS,
  PublicPlan,
  TestimonialItem,
} from '../data/defaultCms';

interface CmsResponse {
  sections: Record<string, { title?: string; subtitle?: string; content_json?: Record<string, unknown> }>;
  testimonials: TestimonialItem[];
  plans: PublicPlan[];
}

export function usePublicCms() {
  return useQuery({
    queryKey: ['public-cms'],
    queryFn: async (): Promise<CmsResponse> => {
      try {
        const res = await apiClient.get<{ data: CmsResponse }>('/public/cms');
        const payload = res.data.data;
        return {
          sections: payload.sections ?? {},
          testimonials: payload.testimonials?.length ? payload.testimonials : DEFAULT_TESTIMONIALS,
          plans: payload.plans?.length ? payload.plans : DEFAULT_PUBLIC_PLANS,
        };
      } catch {
        return {
          sections: {},
          testimonials: DEFAULT_TESTIMONIALS,
          plans: DEFAULT_PUBLIC_PLANS,
        };
      }
    },
    staleTime: 5 * 60 * 1000,
  });
}
